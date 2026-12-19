<?php

use App\Enums\PeriodStatus;
use App\Ledger\Exceptions\PeriodClosed;
use App\Ledger\LedgerPoster;
use App\Ledger\PostingLine;
use App\Livewire\Ledger\Periods;
use App\Models\AuditRecord;
use App\Models\FinancialPeriod;
use App\Models\Membership;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

it('opens the current month when a workspace is created and a new month on first posting', function () {
    $workspace = Workspace::factory()->personal()->create();

    expect(FinancialPeriod::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->count())->toBe(1);

    postEntry($workspace, [
        PostingLine::debit(ledgerAccount($workspace, 'cash'), egp('1')),
        PostingLine::credit(ledgerAccount($workspace, 'opening_equity'), egp('1')),
    ], date: '2027-02-10');

    $february = FinancialPeriod::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->whereDate('starts_on', '2027-02-01')->sole();
    expect($february->status)->toBe(PeriodStatus::Open)
        ->and($february->ends_on->toDateString())->toBe('2027-02-28');
});

it('refuses posting and reversing into a closed month, naming the period', function () {
    $workspace = Workspace::factory()->business()->create();
    $entry = postEntry($workspace, [
        PostingLine::debit(ledgerAccount($workspace, 'cash'), egp('100')),
        PostingLine::credit(ledgerAccount($workspace, 'opening_equity'), egp('100')),
    ], date: '2026-09-10');
    FinancialPeriod::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->whereDate('starts_on', '2026-09-01')->update(['status' => 'closed']);

    expect(fn () => postEntry($workspace, [
        PostingLine::debit(ledgerAccount($workspace, 'cash'), egp('5')),
        PostingLine::credit(ledgerAccount($workspace, 'opening_equity'), egp('5')),
    ], date: '2026-09-15'))->toThrow(PeriodClosed::class, $workspace->owner->name);

    expect(fn () => app(LedgerPoster::class)->reverse($entry, CarbonImmutable::parse('2026-09-20')))->toThrow(PeriodClosed::class);
});

it('closes and reopens a period only with periods.approve, and audits both', function () {
    $workspace = Workspace::factory()->business()->create();
    $period = FinancialPeriod::factory()->for($workspace)->month('2026-09')->create();
    $accountant = Membership::factory()->inWorkspace($workspace)->role('accountant')->create()->user;
    $manager = Membership::factory()->inWorkspace($workspace)->role('business_manager')->create()->user;

    app(CurrentWorkspace::class)->set($workspace, $manager->activeMembershipIn($workspace)->load('denials'));
    Livewire::actingAs($manager)->test(Periods::class, ['workspace' => $workspace])->call('close', $period->id)->assertForbidden();

    app(CurrentWorkspace::class)->set($workspace, $accountant->activeMembershipIn($workspace)->load('denials'));
    $page = Livewire::actingAs($accountant)->test(Periods::class, ['workspace' => $workspace]);

    $page->call('close', $period->id);
    expect($period->refresh()->isClosed())->toBeTrue()->and($period->closed_by)->toBe($accountant->id);

    $page->call('reopen', $period->id);
    expect($period->refresh()->isClosed())->toBeFalse();

    expect(AuditRecord::query()->where('auditable_type', $period->getMorphClass())->where('auditable_id', $period->id)->where('event', 'updated')->count())->toBe(2);
});
