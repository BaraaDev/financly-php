<?php

use App\Livewire\Settings\Security;
use App\Models\User;
use Laravel\Passkeys\Passkey;
use Livewire\Livewire;

function passkeyFor(User $user, string $name = 'Chrome · macOS'): Passkey
{
    return $user->passkeys()->create([
        'name' => $name,
        'credential_id' => fake()->uuid(),
        'credential' => ['publicKeyCredentialId' => fake()->uuid()],
    ]);
}

it('asks the browser to create a passkey once the password is confirmed', function () {
    $user = User::factory()->withPersonalWorkspace()->create();
    session()->put('auth.password_confirmed_at', time());

    Livewire::actingAs($user)->test(Security::class)
        ->call('addPasskey')
        ->assertNoRedirect()
        ->assertDispatched('register-passkey');
});

it('sends the user to confirm their password before adding a passkey', function () {
    $user = User::factory()->withPersonalWorkspace()->create();

    Livewire::actingAs($user)->test(Security::class)
        ->call('addPasskey')
        ->assertRedirect(route('password.confirm'))
        ->assertNotDispatched('register-passkey');
});

it('lists and removes the user\'s own passkeys only', function () {
    $user = User::factory()->withPersonalWorkspace()->create();
    $passkey = passkeyFor($user);
    $othersPasskey = passkeyFor(User::factory()->create(), 'Someone else');
    session()->put('auth.password_confirmed_at', time());

    Livewire::actingAs($user)->test(Security::class)
        ->assertSee('Chrome · macOS')
        ->assertDontSee('Someone else')
        ->call('deletePasskey', $passkey->id)
        ->assertDontSee('Chrome · macOS');

    expect($user->passkeys()->count())->toBe(0);

    Livewire::actingAs($user)->test(Security::class)
        ->call('deletePasskey', $othersPasskey->id)
        ->assertNotFound();

    expect($othersPasskey->fresh())->not->toBeNull();
});

it('offers passkey options to a signed-in user with a confirmed password', function () {
    $user = User::factory()->withPersonalWorkspace()->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->getJson('/user/passkeys/options')
        ->assertOk()
        ->assertJsonStructure(['options' => ['challenge', 'rp', 'user']]);
});
