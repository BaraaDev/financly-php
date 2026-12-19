<?php

use App\Livewire\Settings\Security;
use App\Models\User;
use App\Support\SessionRegistry;
use Livewire\Livewire;

function insertSession(User $user, string $id, string $agent): void
{
    sessionHandler()->write($id, 'payload');
    app(SessionRegistry::class)->record($user->id, $id, '10.0.0.1', $agent);
}

function sessionHandler(): SessionHandlerInterface
{
    return app('session')->driver()->getHandler();
}

it('lists web sessions and mobile devices', function () {
    $user = User::factory()->withPersonalWorkspace()->create();
    insertSession($user, 'session-a', 'Mozilla/5.0 (Macintosh) Chrome/120');
    $user->createToken('iPhone 16');

    $this->actingAs($user);

    Livewire::test(Security::class)
        ->assertSee('10.0.0.1')
        ->assertSee('iPhone 16');
});

it('ends another web session', function () {
    $user = User::factory()->withPersonalWorkspace()->create();
    insertSession($user, 'session-a', 'Chrome');
    $this->actingAs($user);

    Livewire::test(Security::class)->call('endSession', 'session-a');

    expect(sessionHandler()->read('session-a'))->toBe('')
        ->and(app(SessionRegistry::class)->sessionsOf($user->id))->toBe([]);
});

it('signs a mobile device out by revoking its token', function () {
    $user = User::factory()->withPersonalWorkspace()->create();
    $token = $user->createToken('iPhone 16');
    $this->actingAs($user);

    Livewire::test(Security::class)->call('revokeDevice', $token->accessToken->id);

    expect($user->tokens()->count())->toBe(0);
});

it('cannot end sessions or devices of another user', function () {
    $user = User::factory()->withPersonalWorkspace()->create();
    $other = User::factory()->create();
    insertSession($other, 'other-session', 'Chrome');
    $token = $other->createToken('Other phone');
    $this->actingAs($user);

    Livewire::test(Security::class)
        ->call('endSession', 'other-session')
        ->call('revokeDevice', $token->accessToken->id);

    expect(sessionHandler()->read('other-session'))->toBe('payload')
        ->and($other->tokens()->count())->toBe(1);
});

it('does not list sessions that ended or expired elsewhere', function () {
    $user = User::factory()->withPersonalWorkspace()->create();
    insertSession($user, 'live-session', 'Firefox');
    insertSession($user, 'gone-session', 'Chrome');
    sessionHandler()->destroy('gone-session');
    $this->actingAs($user);

    Livewire::test(Security::class)
        ->assertSee('Firefox')
        ->assertDontSee('Chrome');
});

it('records the signed-in user\'s session when they browse', function () {
    $user = User::factory()->withPersonalWorkspace()->create();

    $this->actingAs($user)->get(route('settings.security'))->assertOk();

    expect(app(SessionRegistry::class)->sessionsOf($user->id, session()->getId()))->toHaveKey(session()->getId());
});
