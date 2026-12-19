<?php

use App\Livewire\Settings\Security;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

function insertSession(User $user, string $id, string $agent): void
{
    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => $user->id,
        'ip_address' => '10.0.0.1',
        'user_agent' => $agent,
        'payload' => '',
        'last_activity' => now()->timestamp,
    ]);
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

    expect(DB::table('sessions')->where('id', 'session-a')->exists())->toBeFalse();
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

    expect(DB::table('sessions')->where('id', 'other-session')->exists())->toBeTrue()
        ->and($other->tokens()->count())->toBe(1);
});
