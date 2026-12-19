<?php

use App\Enums\Appearance;
use App\Models\User;

it('renders Arabic right to left by default', function () {
    $user = User::factory()->withPersonalWorkspace()->create();

    $this->actingAs($user)->get(route('dashboard', $user->defaultWorkspace))
        ->assertSee('<html lang="ar" dir="rtl"', false)
        ->assertSee('data-appearance="system"', false)
        ->assertSee('prefers-color-scheme: dark', false);
});

it('renders English left to right with dark appearance', function () {
    $user = User::factory()->english()->withPersonalWorkspace()->create(['appearance' => Appearance::Dark]);

    $this->actingAs($user)->get(route('dashboard', $user->defaultWorkspace))
        ->assertSee('<html lang="en" dir="ltr" class="dark"', false)
        ->assertSee('Add your first account')
        ->assertDontSee('أضف أول حساب');
});

it('saves language and appearance from the top bar', function () {
    $user = User::factory()->withPersonalWorkspace()->create();

    $this->actingAs($user)
        ->from(route('dashboard', $user->defaultWorkspace))
        ->post(route('preferences.update'), ['locale' => 'en', 'appearance' => 'dark'])
        ->assertRedirect(route('dashboard', $user->defaultWorkspace));

    expect($user->refresh()->locale)->toBe('en')->and($user->appearance)->toBe(Appearance::Dark);

    $this->actingAs($user)->post(route('preferences.update'), ['locale' => 'fr'])->assertSessionHasErrors('locale');
});

it('switches the guest pages language with the toggle', function () {
    $this->get('/login?lang=en')->assertSee('<html lang="en" dir="ltr"', false)->assertSee('Welcome back');
    $this->get('/login')->assertSee('Welcome back');
});
