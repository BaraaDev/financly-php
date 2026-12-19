<?php

use App\Models\User;

it('signs in with the right password', function () {
    $user = User::factory()->withPersonalWorkspace()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/home');

    $this->assertAuthenticatedAs($user);
});

it('blocks sign-in after five failed attempts and says when to retry', function () {
    $this->freezeTime();
    $user = User::factory()->create();

    foreach (range(1, 5) as $attempt) {
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertSessionHasErrors('email');
    }

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => __('auth.throttle', ['seconds' => 60])]);

    $this->assertGuest();
});
