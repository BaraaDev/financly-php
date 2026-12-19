<?php

use App\Enums\Appearance;
use App\Livewire\Settings\Show;
use App\Models\User;
use Livewire\Livewire;

it('updates profile, language, appearance and accountant mode', function () {
    $user = User::factory()->withPersonalWorkspace()->create();

    Livewire::actingAs($user)->test(Show::class)
        ->set('name', 'Mohamed Ali')
        ->set('locale', 'en')
        ->set('appearance', 'dark')
        ->set('accountant_mode', true)
        ->call('save')
        ->assertHasNoErrors();

    $user->refresh();
    expect($user->name)->toBe('Mohamed Ali')
        ->and($user->locale)->toBe('en')
        ->and($user->appearance)->toBe(Appearance::Dark)
        ->and($user->accountant_mode)->toBeTrue();
});

it('asks to confirm a new email address', function () {
    $user = User::factory()->withPersonalWorkspace()->create();

    Livewire::actingAs($user)->test(Show::class)
        ->set('email', 'new@example.com')
        ->call('save')
        ->assertHasNoErrors();

    expect($user->refresh()->email)->toBe('new@example.com')
        ->and($user->hasVerifiedEmail())->toBeFalse();
});

it('shows ledger items in a personal space only in accountant mode', function () {
    $user = User::factory()->withPersonalWorkspace()->create();

    $this->actingAs($user)->get(route('dashboard', $user->defaultWorkspace))->assertDontSee(__('nav.ledger_entries'));

    $user->update(['accountant_mode' => true]);

    $this->actingAs($user)->get(route('dashboard', $user->defaultWorkspace))->assertSee(__('nav.ledger_entries'));
});
