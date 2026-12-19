<?php

use App\Livewire\Dashboard;
use App\Livewire\Onboarding\FirstAccount;
use App\Livewire\Workspaces\Create;
use App\Models\Membership;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Finance\AccountBalances;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-30 10:00', 'Africa/Cairo'));
});

it('offers the first-account step after a workspace is created through onboarding', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $this->get(route('onboarding'))->assertOk();

    $component = Livewire::test(Create::class)
        ->set('welcome', true)
        ->set('type', 'personal')
        ->set('name', 'مساحتي الشخصية')
        ->set('base_currency', 'EGP')
        ->call('save');

    $workspace = Workspace::query()->where('owner_id', $user->id)->sole();
    $component->assertRedirect(route('onboarding.first-account', $workspace));

    Livewire::test(Create::class)
        ->set('type', 'family')
        ->set('name', 'عائلة علي')
        ->call('save')
        ->assertRedirect(route('dashboard', Workspace::query()->where('type', 'family')->sole()));
});

it('creates the first account with its opening balance and lands on the dashboard showing it', function () {
    $workspace = Workspace::factory()->personal()->create();
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(FirstAccount::class, ['workspace' => $workspace])
        ->assertSee('عملتك وأول حساب')
        ->set('form.name', 'البنك الأهلي · جاري')
        ->set('form.opening_balance', '96420.00')
        ->assertSee('96,420')
        ->call('continue')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard', $workspace));

    $account = MoneyAccount::query()->sole();
    expect($account->kind->value)->toBe('bank')
        ->and((string) AccountBalances::for($workspace)->balanceOf($account)->balance->getAmount())->toBe('96420.00');

    Livewire::actingAs($workspace->owner)->test(Dashboard::class, ['workspace' => $workspace])->assertSee('96,420');
});

it('skips to the dashboard empty state and stops offering the step', function () {
    $workspace = Workspace::factory()->personal()->create();
    $this->actingAs($workspace->owner);
    enterAs($workspace, $workspace->owner);

    Livewire::test(FirstAccount::class, ['workspace' => $workspace])
        ->call('skip')
        ->assertRedirect(route('dashboard', $workspace));

    Livewire::test(Dashboard::class, ['workspace' => $workspace])
        ->assertSee('أضف أول حساب')
        ->assertSee(route('onboarding.first-account', $workspace));
});

it('changes the base currency while the workspace has no entries, and not after', function () {
    $workspace = Workspace::factory()->personal()->create();
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(FirstAccount::class, ['workspace' => $workspace])
        ->set('base_currency', 'SAR')
        ->set('form.name', 'الراجحي')
        ->set('form.opening_balance', '5000')
        ->call('continue')
        ->assertHasNoErrors();

    expect($workspace->refresh()->base_currency)->toBe('SAR')
        ->and(MoneyAccount::query()->sole()->currency)->toBe('SAR');

    Livewire::actingAs($workspace->owner)->test(FirstAccount::class, ['workspace' => $workspace])
        ->set('base_currency', 'USD')
        ->set('form.name', 'Second')
        ->call('continue')
        ->assertHasErrors('base_currency');
});

it('requires permission to add accounts', function () {
    $workspace = Workspace::factory()->family()->create();
    $member = Membership::factory()->inWorkspace($workspace)->role('family_member')->create()->user;

    $this->actingAs($member)->get(route('onboarding.first-account', $workspace))->assertForbidden();
});
