<?php

use App\Models\User;
use App\Support\SessionRegistry;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

it('sends a single-use reset link', function () {
    Notification::fake();
    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email])->assertSessionHas('status');

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
        $this->post('/reset-password', [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
        ])->assertSessionHasNoErrors();

        $this->post('/reset-password', [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'another-new-password',
            'password_confirmation' => 'another-new-password',
        ])->assertSessionHasErrors('email');

        return true;
    });
});

it('ends every other session and mobile token after a reset', function () {
    Notification::fake();
    $user = User::factory()->create();
    $user->createToken('iPhone');
    app('session')->driver()->getHandler()->write('other-device-session', 'payload');
    app(SessionRegistry::class)->record($user->id, 'other-device-session', '10.0.0.1', 'Safari');

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
        $this->post('/reset-password', [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
        ]);

        return true;
    });

    expect($user->tokens()->count())->toBe(0)
        ->and(app('session')->driver()->getHandler()->read('other-device-session'))->toBe('')
        ->and(app(SessionRegistry::class)->sessionsOf($user->id))->toBe([]);
});
