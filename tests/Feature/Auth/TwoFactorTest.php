<?php

use App\Models\User;
use PragmaRX\Google2FA\Google2FA;

it('enables and confirms two-step verification', function () {
    $user = User::factory()->withPersonalWorkspace()->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post('/user/two-factor-authentication')
        ->assertSessionHasNoErrors();

    $user->refresh();
    $code = app(Google2FA::class)->getCurrentOtp(decrypt($user->two_factor_secret));

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post('/user/confirmed-two-factor-authentication', ['code' => $code])
        ->assertSessionHasNoErrors();

    expect($user->refresh()->hasTwoFactorEnabled())->toBeTrue();
});

it('asks for a code at sign-in and accepts each recovery code once', function () {
    $user = User::factory()->withTwoFactor()->withPersonalWorkspace()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));
    $this->assertGuest();

    $this->get(route('two-factor.login'))->assertOk()->assertSee(__('auth_ui.two_factor_title'));

    $this->post('/two-factor-challenge', ['recovery_code' => 'recovery-code-one'])->assertRedirect('/home');
    $this->assertAuthenticatedAs($user);

    $this->post('/logout');
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    $this->post('/two-factor-challenge', ['recovery_code' => 'recovery-code-one'])
        ->assertSessionHasErrors('recovery_code');
    $this->assertGuest();
});

it('signs in from the sign-in form when the code is typed with the password', function () {
    $user = User::factory()->withTwoFactor()->withPersonalWorkspace()->create();
    $code = app(Google2FA::class)->getCurrentOtp(decrypt($user->two_factor_secret));

    $this->post('/login', ['email' => $user->email, 'password' => 'password', 'code' => $code])
        ->assertRedirect('/home');

    $this->assertAuthenticatedAs($user);
});

it('accepts a recovery code once on the sign-in form', function () {
    $user = User::factory()->withTwoFactor()->withPersonalWorkspace()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password', 'code' => 'recovery-code-one'])
        ->assertRedirect('/home');
    $this->assertAuthenticatedAs($user);

    $this->post('/logout');
    $this->post('/login', ['email' => $user->email, 'password' => 'password', 'code' => 'recovery-code-one'])
        ->assertSessionHasErrors('code');
    $this->assertGuest();
});

it('rejects a wrong code on the sign-in form', function () {
    $user = User::factory()->withTwoFactor()->withPersonalWorkspace()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password', 'code' => '000000'])
        ->assertSessionHasErrors('code');

    $this->assertGuest();
});

it('does not check the code before the password', function () {
    $user = User::factory()->withTwoFactor()->withPersonalWorkspace()->create();
    $code = app(Google2FA::class)->getCurrentOtp(decrypt($user->two_factor_secret));

    $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password', 'code' => $code])
        ->assertSessionHasErrors('email')
        ->assertSessionDoesntHaveErrors('code');

    $this->assertGuest();
});
