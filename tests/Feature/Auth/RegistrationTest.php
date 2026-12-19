<?php

use App\Enums\WorkspaceType;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

function registrationPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'محمد علي',
        'email' => 'mohamed@example.com',
        'password' => 'correct-horse-battery',
        'password_confirmation' => 'correct-horse-battery',
        'locale' => 'ar',
        'base_currency' => 'EGP',
    ], $overrides);
}

it('shows the registration screen', function () {
    $this->get('/register')->assertOk()->assertSee(__('auth_ui.create_account'));
});

it('creates the user and their personal workspace together', function () {
    Notification::fake();

    $this->post('/register', registrationPayload())->assertRedirect('/home');

    $user = User::query()->where('email', 'mohamed@example.com')->sole();
    $workspace = $user->defaultWorkspace;

    expect($workspace->type)->toBe(WorkspaceType::Personal)
        ->and($workspace->owner_id)->toBe($user->id)
        ->and($workspace->base_currency)->toBe('EGP')
        ->and($user->email_verified_at)->toBeNull()
        ->and($user->locale)->toBe('ar');

    Notification::assertSentTo($user, VerifyEmail::class);
});

it('keeps financial screens closed until the email is confirmed', function () {
    $user = User::factory()->unverified()->withPersonalWorkspace()->create();

    $this->actingAs($user)->get('/home')->assertRedirect(route('verification.notice'));
});

it('requires passwords of at least 10 characters', function () {
    $this->post('/register', registrationPayload(['password' => 'short', 'password_confirmation' => 'short']))
        ->assertSessionHasErrors('password');

    expect(User::count())->toBe(0);
});

it('rejects passwords found in known breaches', function () {
    $password = 'correct-horse-battery';
    $hash = strtoupper(sha1($password));

    Http::swap(new HttpFactory);
    Http::fake(['api.pwnedpasswords.com/range/*' => Http::response(substr($hash, 5).':42')]);

    $this->post('/register', registrationPayload())->assertSessionHasErrors('password');

    expect(User::count())->toBe(0);
});

it('rejects an unsupported base currency', function () {
    $this->post('/register', registrationPayload(['base_currency' => 'XXX']))->assertSessionHasErrors('base_currency');
});
