<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('locale', 2)->default('ar')->after('email');
            $table->string('appearance', 6)->default('system')->after('locale');
            $table->boolean('accountant_mode')->default(false)->after('appearance');
            $table->foreignId('default_workspace_id')->nullable()->after('accountant_mode')->constrained('workspaces')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('default_workspace_id');
            $table->dropColumn(['locale', 'appearance', 'accountant_mode']);
        });
    }
};
