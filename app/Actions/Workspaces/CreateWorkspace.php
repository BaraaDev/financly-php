<?php

namespace App\Actions\Workspaces;

use App\Enums\MembershipStatus;
use App\Enums\WorkspaceType;
use App\Ledger\ChartOfAccounts\CategoryTemplate;
use App\Ledger\ChartOfAccounts\ChartTemplate;
use App\Ledger\ChartOfAccounts\ExtendedCategories;
use App\Ledger\ChartOfAccounts\ExtendedChart;
use App\Ledger\LedgerPoster;
use App\Models\Membership;
use App\Models\User;
use App\Models\Workspace;
use App\Support\WorkspaceRoles;
use Illuminate\Support\Facades\DB;

class CreateWorkspace
{
    /**
     * Create a workspace with its owner membership, default roles, chart of accounts and categories (FR-008, FR-009, FR-028; specs/004 FR-014).
     * A business also starts with the extended chart and its categories.
     */
    public function handle(User $owner, WorkspaceType $type, string $name, string $baseCurrency): Workspace
    {
        return DB::transaction(function () use ($owner, $type, $name, $baseCurrency): Workspace {
            $workspace = Workspace::create([
                'type' => $type,
                'name' => $name,
                'base_currency' => $baseCurrency,
                'owner_id' => $owner->id,
            ]);

            $this->provision($workspace);

            return $workspace;
        });
    }

    /**
     * Give an existing workspace row everything a new workspace needs.
     */
    public function provision(Workspace $workspace): void
    {
        WorkspaceRoles::createFor($workspace);

        $membership = Membership::create([
            'workspace_id' => $workspace->id,
            'user_id' => $workspace->owner_id,
            'role' => $workspace->type->ownerRole(),
            'status' => MembershipStatus::Active,
            'joined_at' => now(),
        ]);

        $membership->syncRoleAssignment();

        ChartTemplate::apply($workspace);
        ExtendedChart::install($workspace);
        CategoryTemplate::apply($workspace);
        ExtendedCategories::apply($workspace);
        app(LedgerPoster::class)->periodFor($workspace, now());
    }
}
