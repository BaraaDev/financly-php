<?php

use App\Enums\LedgerAccountType;
use App\Ledger\ChartOfAccounts\ExtendedChart;
use App\Livewire\Ledger\ChartOfAccounts;
use App\Models\Category;
use App\Models\LedgerAccount;
use App\Models\Membership;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Livewire;

function accountByCode(Workspace $workspace, string $code): ?LedgerAccount
{
    return LedgerAccount::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->where('code', $code)->first();
}

/**
 * A business created before the extended chart existed: only the default chart.
 */
function businessWithoutExtendedChart(): Workspace
{
    $workspace = Workspace::factory()->business()->create();
    $extended = LedgerAccount::query()->withoutGlobalScopes()
        ->where('workspace_id', $workspace->id)
        ->whereIn('code', array_column(ExtendedChart::definitions(), 'code'))
        ->pluck('id');

    Category::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->whereNull('system_key')->delete();
    LedgerAccount::query()->withoutGlobalScopes()
        ->where('workspace_id', $workspace->id)
        ->where(fn (Builder $query) => $query->whereIn('id', $extended)->orWhereIn('parent_id', $extended))
        ->delete();

    return $workspace;
}

it('starts a new business with every extended account under the default chart', function () {
    $workspace = Workspace::factory()->business()->create();

    expect(ExtendedChart::missing($workspace))->toBe(0)
        ->and(accountByCode($workspace, '1500'))
        ->type->toBe(LedgerAccountType::Asset)
        ->is_postable->toBeFalse()
        ->system_key->toBeNull()
        ->parent_id->toBe(accountByCode($workspace, '1000')->id)
        ->and(accountByCode($workspace, '5701'))
        ->type->toBe(LedgerAccountType::Expense)
        ->is_postable->toBeTrue()
        ->parent_id->toBe(accountByCode($workspace, '5700')->id);
});

it('adds every extended account to a business that has only the default chart', function () {
    $workspace = businessWithoutExtendedChart();
    $systemAccounts = LedgerAccount::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->whereNotNull('system_key')->count();

    expect(ExtendedChart::missing($workspace))->toBe(count(ExtendedChart::definitions()))
        ->and(ExtendedChart::install($workspace))->toBe(count(ExtendedChart::definitions()))
        ->and(accountByCode($workspace, '1510')->parent_id)->toBe(accountByCode($workspace, '1500')->id)
        ->and(LedgerAccount::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->whereNotNull('system_key')->count())->toBe($systemAccounts);
});

it('adds only what is missing when installed again', function () {
    $workspace = Workspace::factory()->business()->create();
    accountByCode($workspace, '1510')->delete();

    expect(ExtendedChart::missing($workspace))->toBe(1)
        ->and(ExtendedChart::install($workspace))->toBe(1)
        ->and(ExtendedChart::missing($workspace))->toBe(0)
        ->and(accountByCode($workspace, '1510'))->not->toBeNull();
});

it('leaves a code the business already uses, and the accounts that would go under it', function () {
    $workspace = businessWithoutExtendedChart();
    $own = LedgerAccount::factory()->for($workspace)->create([
        'code' => '1500',
        'name_ar' => 'معدات المحل',
        'type' => LedgerAccountType::Asset,
        'parent_id' => accountByCode($workspace, '1000')->id,
        'is_postable' => true,
    ]);

    $added = ExtendedChart::install($workspace);

    expect($added)->toBe(count(ExtendedChart::definitions()) - 9)
        ->and($own->refresh()->name_ar)->toBe('معدات المحل')
        ->and(accountByCode($workspace, '1510'))->toBeNull()
        ->and(accountByCode($workspace, '1600'))->not->toBeNull()
        ->and(ExtendedChart::missing($workspace))->toBe(0);
});

it('offers nothing to a workspace that is not a business', function (string $type) {
    $workspace = Workspace::factory()->{$type}()->create();

    expect(ExtendedChart::missing($workspace))->toBe(0)
        ->and(ExtendedChart::install($workspace))->toBe(0)
        ->and(accountByCode($workspace, '1500'))->toBeNull();
})->with(['personal', 'family']);

it('offers the extended chart on the screen until it is installed', function () {
    $workspace = businessWithoutExtendedChart();
    app(CurrentWorkspace::class)->set($workspace, $workspace->owner->activeMembershipIn($workspace));

    Livewire::actingAs($workspace->owner)->test(ChartOfAccounts::class, ['workspace' => $workspace])
        ->assertSee(__('ledger_ui.extended_chart'))
        ->call('installExtendedChart')
        ->assertDontSee(__('ledger_ui.extended_chart'))
        ->assertSee('الأصول الثابتة');

    expect(ExtendedChart::missing($workspace))->toBe(0);
});

it('installs the extended chart only with ledger.approve', function () {
    $workspace = businessWithoutExtendedChart();
    $manager = Membership::factory()->inWorkspace($workspace)->role('business_manager')->create()->user;
    app(CurrentWorkspace::class)->set($workspace, $manager->activeMembershipIn($workspace)->load('denials'));

    Livewire::actingAs($manager)->test(ChartOfAccounts::class, ['workspace' => $workspace])
        ->assertDontSee(__('ledger_ui.extended_chart'))
        ->call('installExtendedChart')
        ->assertForbidden();

    expect(accountByCode($workspace, '1500'))->toBeNull();
});
