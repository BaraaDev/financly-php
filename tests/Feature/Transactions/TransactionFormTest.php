<?php

use App\Enums\PeriodStatus;
use App\Enums\TransactionKind;
use App\Ledger\LedgerPoster;
use App\Livewire\Transactions\Form;
use App\Models\ExchangeRate;
use App\Models\Membership;
use App\Models\MoneyAccount;
use App\Models\Transaction;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-30 10:00', 'Africa/Cairo'));
});

it('records an expense in four steps after the amount', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('10000')->create();
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(Form::class, ['workspace' => $workspace])
        ->call('open')
        ->assertSet('form.money_account', $nbe->ulid)
        ->assertSet('form.occurred_on', '2026-10-30')
        ->set('form.amount', '1250')
        ->call('pickCategory', category($workspace, 'groceries')->ulid)
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('transaction-saved')
        ->assertDispatched('toast', message: 'تم حفظ المصروف · 1,250.00 ج.م');

    expect(Transaction::query()->sole())->amount_minor->toBe(125_000)->description->toBe('البقالة');
});

it('validates the amount, the category and the account', function () {
    $workspace = Workspace::factory()->personal()->create();
    MoneyAccount::factory()->for($workspace)->bank()->create();
    $archived = MoneyAccount::factory()->for($workspace)->bank()->archived()->create();
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(Form::class, ['workspace' => $workspace])
        ->call('open')
        ->set('form.amount', '0')
        ->call('save')
        ->assertHasErrors(['form.amount', 'form.category'])
        ->set('form.money_account', $archived->ulid)
        ->set('form.amount', '10')
        ->set('form.category', category($workspace, 'salary')->ulid)
        ->call('save')
        ->assertHasErrors(['form.money_account', 'form.category']);
});

it('warns when an expense is more than the balance but still saves it', function () {
    $workspace = Workspace::factory()->personal()->create();
    $wallet = MoneyAccount::factory()->for($workspace)->ewallet()->withOpeningBalance('3180')->create();
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(Form::class, ['workspace' => $workspace])
        ->call('open', 'expense', null, $wallet->ulid)
        ->set('form.amount', '4000')
        ->assertSee('المبلغ أكبر من رصيد الحساب. يمكنك الحفظ، وسيصبح الرصيد سالبًا.')
        ->call('pickCategory', category($workspace, 'groceries')->ulid)
        ->call('save')
        ->assertHasNoErrors();

    expect(Transaction::query()->count())->toBe(1);
});

it('keeps the form and asks for a missing rate inline, then saves', function () {
    $workspace = Workspace::factory()->personal()->create();
    $usd = MoneyAccount::factory()->for($workspace)->bank()->inCurrency('USD')->create();
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(Form::class, ['workspace' => $workspace])
        ->call('open', 'income', null, $usd->ulid)
        ->set('form.amount', '180')
        ->call('pickCategory', category($workspace, 'freelance')->ulid)
        ->set('form.description', 'مشروع تصميم')
        ->call('save')
        ->assertSet('missingRate', ['from' => 'USD', 'to' => 'EGP', 'date' => '2026-10-30'])
        ->assertSet('form.description', 'مشروع تصميم')
        ->assertSee('لا يوجد سعر USD مقابل EGP بتاريخ 2026-10-30')
        ->set('rateValue', '48.50')
        ->call('saveRate')
        ->assertHasNoErrors()
        ->assertDispatched('transaction-saved');

    expect(ExchangeRate::query()->sole()->rate)->toBe('48.5000000000')
        ->and(Transaction::query()->sole()->base_amount_minor)->toBe(873_000);
});

it('tells members who cannot add rates whom to ask', function () {
    $workspace = Workspace::factory()->family()->create();
    $usd = MoneyAccount::factory()->for($workspace)->bank()->inCurrency('USD')->create();
    $member = Membership::factory()->inWorkspace($workspace)->role('family_member')->create()->user;
    enterAs($workspace, $member);

    Livewire::actingAs($member)->test(Form::class, ['workspace' => $workspace])
        ->call('open', 'income', null, $usd->ulid)
        ->set('form.amount', '180')
        ->call('pickCategory', category($workspace, 'freelance')->ulid)
        ->call('save')
        ->assertSee('اطلب من '.$workspace->owner->name)
        ->call('saveRate')
        ->assertForbidden();
});

it('shows the closed-period banner', function () {
    $workspace = Workspace::factory()->personal()->create();
    MoneyAccount::factory()->for($workspace)->bank()->create();
    app(LedgerPoster::class)->periodFor($workspace, CarbonImmutable::parse('2026-09-01'))->update(['status' => PeriodStatus::Closed]);
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(Form::class, ['workspace' => $workspace])
        ->call('open')
        ->set('form.amount', '100')
        ->set('form.occurred_on', '2026-09-15')
        ->call('pickCategory', category($workspace, 'groceries')->ulid)
        ->call('save')
        ->assertSee('مُقفلة')
        ->assertSee($workspace->owner->name);

    expect(Transaction::query()->count())->toBe(0);
});

it('shows the conflict card when someone saved first, and loads their version', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create();
    $expense = record($nbe, TransactionKind::Expense, '650', category($workspace, 'groceries'));
    enterAs($workspace, $workspace->owner);

    $tab = Livewire::actingAs($workspace->owner)->test(Form::class, ['workspace' => $workspace])
        ->call('open', 'expense', $expense->ulid)
        ->assertSet('form.amount', '650.00');

    Livewire::actingAs($workspace->owner)->test(Form::class, ['workspace' => $workspace])
        ->call('open', 'expense', $expense->ulid)
        ->set('form.amount', '700')
        ->call('save')
        ->assertHasNoErrors();

    $tab->set('form.amount', '800')
        ->call('save')
        ->assertSee('تعارض في التعديل')
        ->set('comparing', true)
        ->assertSee('700.00')
        ->call('showLatest')
        ->assertSet('form.amount', '700.00')
        ->assertSet('form.version', 2)
        ->assertSet('conflict', null);

    expect((string) $expense->refresh()->amount->getAmount())->toBe('700.00');
});

it('attaches receipts while recording', function () {
    Storage::fake('local');
    $workspace = Workspace::factory()->personal()->create();
    MoneyAccount::factory()->for($workspace)->bank()->create();
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(Form::class, ['workspace' => $workspace])
        ->call('open')
        ->set('form.amount', '1240')
        ->call('pickCategory', category($workspace, 'groceries')->ulid)
        ->set('form.attachments', [UploadedFile::fake()->image('receipt.jpg')])
        ->call('save')
        ->assertHasNoErrors();

    expect(Transaction::query()->sole()->attachments()->count())->toBe(1);
});

it('offers a category search only when the list is long', function (string $type, bool $isOffered) {
    $workspace = Workspace::factory()->{$type}()->create();
    MoneyAccount::factory()->for($workspace)->bank()->create();
    enterAs($workspace, $workspace->owner);

    $form = Livewire::actingAs($workspace->owner)->test(Form::class, ['workspace' => $workspace])->call('open');

    $isOffered
        ? $form->assertSee(__('transactions.search_categories'))
        : $form->assertDontSee(__('transactions.search_categories'));
})->with([
    'a business with the extended categories' => ['business', true],
    'a personal workspace' => ['personal', false],
]);

it('reads nothing for the form until it is opened', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create(['name' => 'البنك الأهلي']);
    enterAs($workspace, $workspace->owner);

    $component = Livewire::actingAs($workspace->owner)->test(Form::class, ['workspace' => $workspace]);

    DB::enableQueryLog();
    $component->call('$refresh');
    expect(collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_contains($sql, 'money_accounts')))->toBeEmpty();
    $component->assertDontSee($nbe->name);

    $component->call('open')->assertSee($nbe->name);
});
