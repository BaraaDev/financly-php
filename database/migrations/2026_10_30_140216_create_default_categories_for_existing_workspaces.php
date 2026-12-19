<?php

use App\Ledger\ChartOfAccounts\CategoryTemplate;
use App\Models\Workspace;
use Illuminate\Database\Migrations\Migration;

/**
 * Gives workspaces created before categories existed their default categories (FR-014). Safe to repeat.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Workspace::query()->each(fn (Workspace $workspace) => CategoryTemplate::apply($workspace));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};
