<?php

use App\Enums\TransactionKind;
use App\Livewire\ApplePay\Setup;
use App\Livewire\Dashboard;
use App\Models\ApplePayPayment;
use App\Models\ExchangeRate;
use App\Models\Membership;
use App\Models\MoneyAccount;
use App\Models\Transaction;
use App\Models\Workspace;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Livewire;

it('issues a token that can only send Apple Pay payments, with the workspace address that names no account', function () {
    $workspace = Workspace::factory()->personal()->create();
    enterAs($workspace, $workspace->owner);

    $page = Livewire::actingAs($workspace->owner)->test(Setup::class, ['workspace' => $workspace])
        ->call('createLink')
        ->assertSet('url', url("/api/v1/workspaces/{$workspace->ulid}/apple-pay"));

    $token = $workspace->owner->tokens()->sole();

    expect($token->name)->toBe('Apple Pay')
        ->and($token->abilities)->toBe(['apple-pay:record'])
        ->and(PersonalAccessToken::findToken($page->get('token'))->is($token))->toBeTrue();

    $page->assertSee('Bearer '.$page->get('token'));
});

it('records a waiting payment as an expense from the account and category picked for it, on the day it was paid', function () {
    $workspace = Workspace::factory()->personal()->create();
    $account = MoneyAccount::factory()->for($workspace)->bank()->create();
    $payment = ApplePayPayment::factory()->for($workspace)->create(['number' => '1240.50', 'merchant' => '  Carrefour   Maadi ', 'card' => 'NBE Visa']);
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(Setup::class, ['workspace' => $workspace])
        ->assertSee('Carrefour')
        ->set("choices.{$payment->ulid}.account", $account->ulid)
        ->set("choices.{$payment->ulid}.category", category($workspace, 'groceries')->ulid)
        ->call('assign', $payment->ulid)
        ->assertHasNoErrors()
        ->assertDispatched('toast', message: 'تم تسجيل 1,240.50 ج.م — Carrefour Maadi')
        ->assertDontSee('Carrefour');

    $transaction = Transaction::query()->sole();

    expect($transaction->kind)->toBe(TransactionKind::Expense)
        ->and($transaction->amount->getAmount()->__toString())->toBe('1240.50')
        ->and($transaction->occurred_on->toDateString())->toBe('2026-10-30')
        ->and($transaction->money_account_id)->toBe($account->id)
        ->and($transaction->category_id)->toBe(category($workspace, 'groceries')->id)
        ->and($transaction->description)->toBe('Carrefour Maadi')
        ->and($transaction->note)->toBe('Apple Pay · NBE Visa')
        ->and($transaction->journal_entry_id)->not->toBeNull()
        ->and($payment->refresh()->transaction_id)->toBe($transaction->id);
});

it('converts a payment in another currency at the rate of the day it was paid and keeps the amount as paid', function () {
    $workspace = Workspace::factory()->personal()->create();
    $account = MoneyAccount::factory()->for($workspace)->bank()->create();
    ExchangeRate::factory()->for($workspace)->usdToEgp('48.50', '2026-10-28')->create();
    ExchangeRate::factory()->for($workspace)->usdToEgp('50.00', '2026-11-02')->create();
    $payment = ApplePayPayment::factory()->for($workspace)->in('USD', '10.00')->create();
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(Setup::class, ['workspace' => $workspace])
        ->set("choices.{$payment->ulid}.account", $account->ulid)
        ->set("choices.{$payment->ulid}.category", category($workspace, 'groceries')->ulid)
        ->call('assign', $payment->ulid)
        ->assertHasNoErrors();

    expect(Transaction::query()->sole())
        ->amount->getAmount()->__toString()->toBe('485.00')
        ->note->toBe('Apple Pay · 10.00 USD');
});

it('keeps the payment waiting when its currency has no exchange rate', function () {
    $workspace = Workspace::factory()->personal()->create();
    $account = MoneyAccount::factory()->for($workspace)->bank()->create();
    $payment = ApplePayPayment::factory()->for($workspace)->in('USD', '10.00')->create();
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(Setup::class, ['workspace' => $workspace])
        ->set("choices.{$payment->ulid}.account", $account->ulid)
        ->set("choices.{$payment->ulid}.category", category($workspace, 'groceries')->ulid)
        ->call('assign', $payment->ulid)
        ->assertHasErrors("choices.{$payment->ulid}.account");

    $this->assertDatabaseCount('transactions', 0);
    expect($payment->refresh()->transaction_id)->toBeNull();
});

it('records nothing for an account of another workspace or a category that is not an expense', function () {
    $workspace = Workspace::factory()->personal()->create();
    $foreignAccount = MoneyAccount::factory()->for(Workspace::factory()->personal())->bank()->create();
    $payment = ApplePayPayment::factory()->for($workspace)->create();
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(Setup::class, ['workspace' => $workspace])
        ->set("choices.{$payment->ulid}.account", $foreignAccount->ulid)
        ->set("choices.{$payment->ulid}.category", category($workspace, 'salary')->ulid)
        ->call('assign', $payment->ulid)
        ->assertHasErrors([
            "choices.{$payment->ulid}.account" => 'القيمة المختارة في الحساب غير موجودة.',
            "choices.{$payment->ulid}.category" => 'القيمة المختارة في التصنيف غير موجودة.',
        ]);

    $this->assertDatabaseCount('transactions', 0);
});

it('dismisses a waiting payment without recording it', function () {
    $workspace = Workspace::factory()->personal()->create();
    $payment = ApplePayPayment::factory()->for($workspace)->create();
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(Setup::class, ['workspace' => $workspace])
        ->call('dismiss', $payment->ulid);

    $this->assertModelMissing($payment);
    $this->assertDatabaseCount('transactions', 0);
});

it('cannot reach a payment of another workspace', function (string $action) {
    $workspace = Workspace::factory()->personal()->create();
    $otherPayment = ApplePayPayment::factory()->for(Workspace::factory()->personal())->create(['merchant' => 'Elsewhere']);
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(Setup::class, ['workspace' => $workspace])
        ->assertDontSee('Elsewhere')
        ->call($action, $otherPayment->ulid)
        ->assertNotFound();

    $this->assertModelExists($otherPayment);
})->with(['assign', 'dismiss']);

it('tells the dashboard how many payments wait for their account', function () {
    $workspace = Workspace::factory()->personal()->create();
    ApplePayPayment::factory()->for($workspace)->count(2)->create();
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(Dashboard::class, ['workspace' => $workspace])
        ->assertSee('2 دفعات Apple Pay بانتظار تحديد حسابها.')
        ->assertSee(route('apple-pay.setup', $workspace));
});

it('forbids a member who may not record transactions', function () {
    $family = Workspace::factory()->family()->create();
    $viewer = Membership::factory()->inWorkspace($family)->role('read_only')->create()->user;
    enterAs($family, $viewer);

    Livewire::actingAs($viewer)->test(Setup::class, ['workspace' => $family])->assertForbidden();
});
