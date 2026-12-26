<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['transactions', 'debt_payments'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->string('request_fingerprint', 80)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['transactions', 'debt_payments'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropColumn('request_fingerprint');
            });
        }
    }
};
