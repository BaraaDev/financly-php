<?php

use App\Models\User;
use PragmaRX\Google2FA\Google2FA;

it('issues a token for the mobile app', function () {
    $user = User::factory()->withPersonalWorkspace()->create();

    $response = $this->postJson('/api/v1/auth/token', [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => 'iPhone 16',
    ])->assertCreated()
        ->assertJsonPath('user.email', $user->email)
        ->assertJsonCount(1, 'user.workspaces');

    $this->withToken($response->json('token'))->getJson('/api/v1/me')->assertOk()->assertJsonPath('id', $user->id);
    expect($user->tokens()->sole()->name)->toBe('iPhone 16');
});

it('rejects wrong credentials with a neutral message', function () {
    $user = User::factory()->create();

    $this->postJson('/api/v1/auth/token', [
        'email' => $user->email,
        'password' => 'wrong-password',
        'device_name' => 'iPhone',
    ])->assertUnprocessable()->assertJsonValidationErrors('email');
});

it('asks for the two-step code before issuing a token', function () {
    $user = User::factory()->withTwoFactor()->withPersonalWorkspace()->create();
    $payload = ['email' => $user->email, 'password' => 'password', 'device_name' => 'iPhone'];

    $this->postJson('/api/v1/auth/token', $payload)
        ->assertStatus(423)
        ->assertJson(['two_factor_required' => true]);

    $code = app(Google2FA::class)->getCurrentOtp(decrypt($user->two_factor_secret));
    $this->postJson('/api/v1/auth/token', $payload + ['code' => $code])->assertCreated();

    $this->postJson('/api/v1/auth/token', $payload + ['recovery_code' => 'recovery-code-two'])->assertCreated();
    $this->postJson('/api/v1/auth/token', $payload + ['recovery_code' => 'recovery-code-two'])->assertUnprocessable();
});

it('refuses unverified accounts', function () {
    $user = User::factory()->unverified()->create();

    $this->postJson('/api/v1/auth/token', ['email' => $user->email, 'password' => 'password', 'device_name' => 'iPhone'])
        ->assertForbidden()
        ->assertJson(['email_unverified' => true]);
});

it('throttles repeated attempts', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/v1/auth/token', ['email' => $user->email, 'password' => 'bad', 'device_name' => 'iPhone']);
    }

    $this->postJson('/api/v1/auth/token', ['email' => $user->email, 'password' => 'password', 'device_name' => 'iPhone'])
        ->assertTooManyRequests()
        ->assertJsonStructure(['message', 'retry_after']);
});

it('revokes the current token', function () {
    $user = User::factory()->create();
    $token = $user->createToken('iPhone')->plainTextToken;

    $this->withToken($token)->deleteJson('/api/v1/auth/token')->assertNoContent();

    expect($user->tokens()->count())->toBe(0);
});
