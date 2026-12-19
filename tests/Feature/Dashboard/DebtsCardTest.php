<?php

use App\Enums\DebtDirection;
use App\Livewire\Dashboard;
use App\Models\Membership;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-01 12:00', 'Africa/Cairo'));
});

it('shows the same totals as the debts screen, the most overdue debt and what falls due in 30 days', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create();
    $karim = Party::factory()->for($workspace)->create(['name' => 'كريم عادل']);
    $ahmed = Party::factory()->for($workspace)->create(['name' => 'أحمد سامي']);
    $bank = Party::factory()->for($workspace)->create(['name' => 'البنك']);
    lend($workspace, $karim, '10000', $nbe, firstDueOn: '2026-09-18');
    lend($workspace, $ahmed, '12000', $nbe, installments: 6, firstDueOn: '2026-10-05');
    lend($workspace, $bank, '6450', direction: DebtDirection::IOwe, firstDueOn: '2026-10-03');
    enterAs($workspace, $workspace->owner);

    $card = Livewire::actingAs($workspace->owner)->test(Dashboard::class, ['workspace' => $workspace]);
    $debts = $card->instance()->debts;

    expect($debts['summary']['owed_to_me']->getMinorAmount()->toInt())->toBe(2_200_000)
        ->and($debts['summary']['i_owe']->getMinorAmount()->toInt())->toBe(645_000)
        ->and($debts['most_overdue']['debt']->party->name)->toBe('كريم عادل')
        ->and($debts['most_overdue']['amount']->getMinorAmount()->toInt())->toBe(1_000_000)
        ->and($debts['upcoming']->map(fn ($installment) => $installment->debt->party->name)->all())->toBe(['البنك', 'أحمد سامي']);

    $card->assertSee('كريم عادل')->assertSee('22,000')->assertSee('6,450');
});

it('leaves the card out for members who cannot see debts', function () {
    $workspace = Workspace::factory()->business()->create();
    $officer = Membership::factory()->inWorkspace($workspace)->role('inventory_officer')->create()->user;
    enterAs($workspace, $officer);

    Livewire::actingAs($officer)->test(Dashboard::class, ['workspace' => $workspace])
        ->assertDontSeeHtml('data-card="debts"');
});
