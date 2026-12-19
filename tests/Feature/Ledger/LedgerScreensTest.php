<?php

use App\Ledger\PostingLine;
use App\Livewire\Ledger\Entries;
use App\Livewire\Ledger\TrialBalance;
use App\Models\JournalEntry;
use App\Models\Membership;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function ledgerPage(Workspace $workspace, User $user, string $component): Testable
{
    app(CurrentWorkspace::class)->set($workspace, $user->activeMembershipIn($workspace)->load('denials'));
    $user->unsetRelation('roles')->unsetRelation('permissions');

    return Livewire::actingAs($user)->test($component, ['workspace' => $workspace]);
}

it('lets an accountant post a manual entry', function () {
    $workspace = Workspace::factory()->business()->create();
    $accountant = Membership::factory()->inWorkspace($workspace)->role('accountant')->create()->user;

    ledgerPage($workspace, $accountant, Entries::class)
        ->set('posted_on', '2026-10-28')
        ->set('description', 'Capital')
        ->set('lines', [
            ['account_id' => ledgerAccount($workspace, 'bank')->id, 'side' => 'debit', 'amount' => '5000', 'currency' => 'EGP', 'party_id' => null],
            ['account_id' => ledgerAccount($workspace, 'opening_equity')->id, 'side' => 'credit', 'amount' => '5000', 'currency' => 'EGP', 'party_id' => null],
        ])
        ->call('post')
        ->assertHasNoErrors()
        ->assertSee('JE-000001');

    expect(JournalEntry::query()->sole()->created_by)->toBe($accountant->id);
});

it('shows the unbalanced difference and saves nothing', function () {
    $workspace = Workspace::factory()->business()->create();

    ledgerPage($workspace, $workspace->owner, Entries::class)
        ->set('posted_on', '2026-10-28')
        ->set('description', 'Wrong')
        ->set('lines', [
            ['account_id' => ledgerAccount($workspace, 'bank')->id, 'side' => 'debit', 'amount' => '5000', 'currency' => 'EGP', 'party_id' => null],
            ['account_id' => ledgerAccount($workspace, 'opening_equity')->id, 'side' => 'credit', 'amount' => '4000', 'currency' => 'EGP', 'party_id' => null],
        ])
        ->call('post')
        ->assertHasErrors('entry')
        ->assertSee('1,000.00');

    expect(JournalEntry::query()->count())->toBe(0);
});

it('refuses manual entries from members without ledger.add', function () {
    $workspace = Workspace::factory()->business()->create();
    $manager = Membership::factory()->inWorkspace($workspace)->role('business_manager')->create()->user;
    $sales = Membership::factory()->inWorkspace($workspace)->role('sales_staff')->create()->user;

    ledgerPage($workspace, $manager, Entries::class)->call('post')->assertForbidden();

    $this->actingAs($sales)->get(route('ledger.entries', $workspace))->assertForbidden();
});

it('reverses an entry from the list', function () {
    $workspace = Workspace::factory()->business()->create();
    $entry = postEntry($workspace, [
        PostingLine::debit(ledgerAccount($workspace, 'cash'), egp('100')),
        PostingLine::credit(ledgerAccount($workspace, 'opening_equity'), egp('100')),
    ], date: now()->toDateString());

    ledgerPage($workspace, $workspace->owner, Entries::class)
        ->call('reverse', $entry->id)
        ->assertHasNoErrors()
        ->assertSee('JE-000002');

    expect($entry->reversal()->exists())->toBeTrue();
});

it('shows a balanced trial balance', function () {
    $workspace = Workspace::factory()->business()->create();
    postEntry($workspace, [
        PostingLine::debit(ledgerAccount($workspace, 'bank'), egp('5000')),
        PostingLine::credit(ledgerAccount($workspace, 'opening_equity'), egp('5000')),
    ], date: now()->toDateString());

    ledgerPage($workspace, $workspace->owner, TrialBalance::class)
        ->assertSee('5,000.00')
        ->assertSee(__('ledger_ui.balanced'));
});

it('never shows accounting words to a family member', function () {
    $workspace = Workspace::factory()->family()->create();
    $member = Membership::factory()->inWorkspace($workspace)->role('family_member')->create()->user;

    foreach (['dashboard', 'parties.index', 'members.index', 'currencies.rates'] as $route) {
        $this->actingAs($member)->get(route($route, $workspace))
            ->assertDontSee('مدين')
            ->assertDontSee('دائن')
            ->assertDontSee('القيود')
            ->assertDontSee('دفتر الأستاذ');
    }

    $this->actingAs($member)->get(route('ledger.entries', $workspace))->assertForbidden();
});
