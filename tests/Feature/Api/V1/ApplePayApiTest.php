<?php

use App\Models\ApplePayPayment;
use App\Models\Membership;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-30 10:00', 'Africa/Cairo'));
});

/**
 * The address Settings › Apple Pay hands to the iPhone: one per workspace, tied to no account.
 */
function applePayUrl(Workspace $workspace): string
{
    return "/api/v1/workspaces/{$workspace->ulid}/apple-pay";
}

it('keeps a Wallet payment waiting for its account and records no expense yet', function () {
    $workspace = Workspace::factory()->personal()->create();
    Sanctum::actingAs($workspace->owner, ['apple-pay:record']);

    $response = $this->postJson(applePayUrl($workspace), ['amount' => 'EGP 1,240.50', 'merchant' => 'Carrefour Maadi', 'card' => 'NBE Visa'])
        ->assertCreated()
        ->assertJsonPath('message', 'وصلت دفعة 1,240.50 ج.م. حدّد حسابها من الموقع.');

    $payment = ApplePayPayment::query()->withoutGlobalScopes()->sole();

    expect($response->json('id'))->toBe($payment->ulid)
        ->and($payment->workspace_id)->toBe($workspace->id)
        ->and($payment->number)->toBe('1240.50')
        ->and($payment->currency)->toBe('EGP')
        ->and($payment->merchant)->toBe('Carrefour Maadi')
        ->and($payment->card)->toBe('NBE Visa')
        ->and($payment->paid_on->toDateString())->toBe('2026-10-30')
        ->and($payment->created_by)->toBe($workspace->owner->id)
        ->and($payment->transaction_id)->toBeNull();

    $this->assertDatabaseCount('transactions', 0);
});

it('leaves the currency open when the phone sends a bare number, and keeps a foreign one as sent', function (string $amount, string $number, ?string $currency) {
    $workspace = Workspace::factory()->personal()->create();
    Sanctum::actingAs($workspace->owner, ['apple-pay:record']);

    $this->postJson(applePayUrl($workspace), ['amount' => $amount])->assertCreated();

    expect(ApplePayPayment::query()->withoutGlobalScopes()->sole())
        ->number->toBe($number)
        ->currency->toBe($currency);
})->with([
    'a bare number' => ['45', '45', null],
    'dollars' => ['$10.00', '10.00', 'USD'],
]);

it('returns 422 with a message for a payment it cannot record', function (array $payload, string $field, string $message) {
    $workspace = Workspace::factory()->personal()->create();
    Sanctum::actingAs($workspace->owner, ['apple-pay:record']);

    $this->postJson(applePayUrl($workspace), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field => $message]);

    $this->assertDatabaseCount('apple_pay_payments', 0);
})->with([
    'no amount' => [[], 'amount', 'المبلغ مطلوب.'],
    'an amount without a number' => [['amount' => 'free'], 'amount', 'يجب أن يكون المبلغ مبلغًا صحيحًا.'],
    'a zero amount' => [['amount' => 'EGP 0.00'], 'amount', 'يجب أن يكون المبلغ أكبر من صفر.'],
]);

it('returns 401 without a token', function () {
    $workspace = Workspace::factory()->personal()->create();

    $this->postJson(applePayUrl($workspace), ['amount' => '45'])->assertUnauthorized();
});

it('returns 403 for a token that was not made for Apple Pay', function () {
    $workspace = Workspace::factory()->personal()->create();
    $mobileAppToken = $workspace->owner->createToken('iPhone', ['api:read', 'api:write'])->plainTextToken;

    $this->withToken($mobileAppToken)->postJson(applePayUrl($workspace), ['amount' => '45'])->assertForbidden();

    $this->assertDatabaseCount('apple_pay_payments', 0);
});

it('returns 403 when an Apple Pay token reaches for the rest of the API', function (string $path) {
    $workspace = Workspace::factory()->personal()->create();
    $applePayToken = $workspace->owner->createToken('Apple Pay', ['apple-pay:record'])->plainTextToken;

    $this->withToken($applePayToken)->getJson(str_replace('{workspace}', $workspace->ulid, $path))->assertForbidden();
})->with([
    'the profile' => ['/api/v1/me'],
    'the transactions of the workspace' => ['/api/v1/workspaces/{workspace}/transactions'],
]);

it('returns 404 for a workspace the token holder does not belong to', function () {
    $workspace = Workspace::factory()->personal()->create();
    Sanctum::actingAs(User::factory()->create(), ['apple-pay:record']);

    $this->postJson(applePayUrl($workspace), ['amount' => '45'])->assertNotFound();

    $this->assertDatabaseCount('apple_pay_payments', 0);
});

it('returns 403 for a member who may not record transactions', function () {
    $family = Workspace::factory()->family()->create();
    Sanctum::actingAs(Membership::factory()->inWorkspace($family)->role('read_only')->create()->user, ['apple-pay:record']);

    $this->postJson(applePayUrl($family), ['amount' => '45'])->assertForbidden();

    $this->assertDatabaseCount('apple_pay_payments', 0);
});
