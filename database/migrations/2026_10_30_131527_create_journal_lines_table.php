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
        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ledger_account_id')->constrained();
            $table->foreignId('party_id')->nullable()->constrained();
            $table->string('side', 6);
            $table->bigInteger('amount_minor');
            $table->char('currency', 3);
            $table->decimal('rate', 20, 10);
            $table->bigInteger('base_amount_minor');
            $table->char('base_currency', 3);
            $table->string('memo')->nullable();
            $table->timestamps();

            $table->foreign('currency')->references('code')->on('currencies');
            $table->index(['workspace_id', 'ledger_account_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('journal_lines');
    }
};
