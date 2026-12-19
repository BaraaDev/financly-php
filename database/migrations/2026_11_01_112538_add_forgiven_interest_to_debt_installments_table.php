<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Interest waived by forgiveness, settlement or write-off; it was never posted, so only the schedule records it (specs/007 research R6).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('debt_installments', function (Blueprint $table) {
            $table->bigInteger('forgiven_interest_minor')->default(0)->after('forgiven_minor');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('debt_installments', function (Blueprint $table) {
            $table->dropColumn('forgiven_interest_minor');
        });
    }
};
