<?php

use App\Enums\TransactionKind;
use App\Livewire\Dashboard;
use App\Models\Membership;
use App\Models\MembershipPermissionDenial;
use App\Models\MoneyAccount;
use App\Models\Workspace;
use App\Support\Finance\DashboardFigures;
use Carbon\CarbonImmutable;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-30 10:00', 'Africa/Cairo'));
});

it('returns the same figures as the web dashboard', function () {
    $workspace = Workspace::factory()->personal()->create();
    $cib = MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('5000')->create();
    record($cib, TransactionKind::Income, '41200', category($workspace, 'salary'), '2026-10-28');
    record($cib, TransactionKind::Expense, '1240', category($workspace, 'groceries'), '2026-10-29');
    record($cib, TransactionKind::Income, '38900', category($workspace, 'salary'), '2026-09-28');
    $web = DashboardFigures::for($workspace, CarbonImmutable::parse('2026-10-01'));
    Sanctum::actingAs($workspace->owner);

    $this->getJson("/api/v1/workspaces/{$workspace->ulid}/dashboard?month=2026-10")
        ->assertOk()
        ->assertJsonPath('net_worth.value.amount', (string) $web['net_worth']['value']->getAmount())
        ->assertJsonPath('available.value.amount', '83860.00')
        ->assertJsonPath('income.value.amount', '41200.00')
        ->assertJsonPath('income.change_percent', 6)
        ->assertJsonPath('expenses.value.amount', '1240.00')
        ->assertJsonCount(6, 'chart')
        ->assertJsonPath('top_categories.0.category.name', 'البقالة')
        ->assertJsonCount(3, 'latest_transactions')
        ->assertJsonPath('coming_soon', ['debts', 'budget', 'goals']);

    enterAs($workspace, $workspace->owner);
    Livewire::actingAs($workspace->owner)->test(Dashboard::class, ['workspace' => $workspace])->assertSee('83,860')->assertSee('+41,200');
});

it('leaves out blocks the member may not view', function () {
    $workspace = Workspace::factory()->business()->create();
    $membership = Membership::factory()->inWorkspace($workspace)->role('accountant')->create();
    MembershipPermissionDenial::create(['membership_id' => $membership->id, 'permission' => 'accounts.view']);
    Sanctum::actingAs($membership->user);

    $this->getJson("/api/v1/workspaces/{$workspace->ulid}/dashboard")
        ->assertOk()
        ->assertJsonMissingPath('net_worth')
        ->assertJsonMissingPath('accounts')
        ->assertJsonPath('income.value.amount', '0.00');
});
