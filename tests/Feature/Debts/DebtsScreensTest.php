<?php

use App\Actions\Debts\WriteOffDebt;
use App\Enums\DebtDirection;
use App\Enums\DebtStatus;
use App\Ledger\LedgerPoster;
use App\Livewire\Debts\Index;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-01 12:00', 'Africa/Cairo'));
    $this->workspace = Workspace::factory()->personal()->create();
    $this->nbe = MoneyAccount::factory()->for($this->workspace)->bank()->create();
    $this->ahmed = Party::factory()->for($this->workspace)->create(['name' => 'أحمد سامي']);
    enterAs($this->workspace, $this->workspace->owner);
});

it('shows an installment as overdue only from the day after its due date', function () {
    $debt = lend($this->workspace, $this->ahmed, '1000', $this->nbe, firstDueOn: '2026-10-05');

    $this->travelTo(CarbonImmutable::parse('2026-10-05 23:00', 'Africa/Cairo'));
    expect($debt->refresh()->load('installments', 'payments')->status())->not->toBe(DebtStatus::Overdue);

    $this->travelTo(CarbonImmutable::parse('2026-10-06 00:30', 'Africa/Cairo'));
    $debt->refresh()->load('installments', 'payments');

    expect($debt->status())->toBe(DebtStatus::Overdue)
        ->and($debt->daysOverdue())->toBe(1)
        ->and(Livewire::actingAs($this->workspace->owner)->test(Index::class, ['workspace' => $this->workspace])->instance()->summary['overdue']->getMinorAmount()->toInt())->toBe(100_000);
});

it('totals what is owed both ways, counts the chips and leaves written-off debts out', function () {
    $karim = Party::factory()->for($this->workspace)->create(['name' => 'كريم عادل']);
    $bank = Party::factory()->for($this->workspace)->create(['name' => 'البنك']);
    lend($this->workspace, $karim, '10000', $this->nbe, firstDueOn: '2026-09-18');
    $ahmed = lend($this->workspace, $this->ahmed, '12000', $this->nbe, installments: 6);
    payDebt($ahmed, '4000', $this->nbe, '2026-09-28');
    lend($this->workspace, $bank, '9900', direction: DebtDirection::IOwe, installments: 3, firstDueOn: '2026-10-15');
    $lost = lend($this->workspace, Party::factory()->for($this->workspace)->create(), '500', $this->nbe, firstDueOn: '2026-12-01');
    app(WriteOffDebt::class)->handle($lost, CarbonImmutable::parse('2026-10-01'));

    $screen = Livewire::actingAs($this->workspace->owner)->test(Index::class, ['workspace' => $this->workspace]);
    $summary = $screen->instance()->summary;

    expect($summary['owed_to_me']->getMinorAmount()->toInt())->toBe(1_800_000)
        ->and($summary['owed_to_me_parties'])->toBe(2)
        ->and($summary['i_owe']->getMinorAmount()->toInt())->toBe(990_000)
        ->and($summary['net']->getMinorAmount()->toInt())->toBe(810_000)
        ->and($summary['overdue']->getMinorAmount()->toInt())->toBe(1_000_000)
        ->and($summary['overdue_parties'])->toBe(['كريم عادل'])
        ->and($screen->instance()->counts)->toBe(['all' => 4, 'owed_to_me' => 3, 'i_owe' => 1, 'overdue' => 1, 'paid' => 0, 'written_off' => 1]);

    $names = fn (string $status): array => $screen->call('setStatus', $status)->instance()->debts->getCollection()->pluck('party.name')->sort()->values()->all();

    $screen->assertSee('كريم عادل')->assertSee('أحمد سامي');

    expect($names('overdue'))->toBe(['كريم عادل'])
        ->and($names('i_owe'))->toBe(['البنك']);
});

it('renders the details page with the schedule, statement and documents tabs', function () {
    $debt = lend($this->workspace, $this->ahmed, '12000', $this->nbe, installments: 6);
    payDebt($debt, '2000', $this->nbe, '2026-09-05');

    $this->actingAs($this->workspace->owner)
        ->get(route('debts.show', [$this->workspace, $debt]))
        ->assertOk()
        ->assertSee('أحمد سامي')
        ->assertSee('10,000');

    $this->get(route('debts.show', [$this->workspace, $debt, 'tab' => 'statement']))->assertOk()->assertSee('12,000.00');
    $this->get(route('debts.show', [$this->workspace, $debt, 'tab' => 'documents']))->assertOk();
    $this->get(route('debts.index', $this->workspace))->assertOk()->assertSee('أحمد سامي');
});

it('hides another workspace\'s debts', function () {
    $other = Workspace::factory()->personal()->create();
    $theirs = lend($other, Party::factory()->for($other)->create(), '100');

    $this->actingAs($this->workspace->owner)->get(route('debts.show', [$this->workspace, $theirs]))->assertNotFound();
});

it('seeds the seven debts of artboard 27 for the demo', function () {
    $this->seed(DemoSeeder::class);
    $owner = User::query()->where('email', 'owner@financly.test')->sole();
    $personal = Workspace::query()->where('owner_id', $owner->id)->where('type', 'personal')->sole();
    enterAs($personal, $owner);

    $screen = Livewire::actingAs($owner)->test(Index::class, ['workspace' => $personal]);

    expect($screen->instance()->counts)->toMatchArray(['all' => 7, 'owed_to_me' => 4, 'i_owe' => 3, 'overdue' => 1])
        ->and($screen->instance()->summary['overdue_parties'])->toBe(['كريم عادل'])
        ->and(app(LedgerPoster::class)->trialBalance($personal, CarbonImmutable::parse('2030-01-01'))->isBalanced())->toBeTrue();
});
