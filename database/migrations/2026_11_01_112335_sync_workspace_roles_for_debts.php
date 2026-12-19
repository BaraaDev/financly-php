<?php

use App\Support\WorkspaceRoles;
use Illuminate\Database\Migrations\Migration;

/**
 * Gives the default roles of existing workspaces the new debts permissions (specs/007 research R10).
 * Per-member grants and denials are not touched.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        WorkspaceRoles::syncAll();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};
