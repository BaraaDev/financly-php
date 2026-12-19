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
        Schema::create('money_accounts', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);
            $table->string('name', 120);
            $table->string('institution', 120)->nullable();
            $table->char('currency', 3);
            $table->foreignId('ledger_account_id')->unique()->constrained('ledger_accounts');
            $table->bigInteger('opening_balance_minor')->default(0);
            $table->date('opened_on');
            $table->bigInteger('low_balance_minor')->nullable();
            $table->bigInteger('credit_limit_minor')->nullable();
            $table->unsignedTinyInteger('payment_day')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->foreign('currency')->references('code')->on('currencies');
            $table->index(['workspace_id', 'archived_at', 'kind']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('money_accounts');
    }
};
