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
        Schema::create('debt_payments', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('debt_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12);
            $table->date('paid_on');
            $table->bigInteger('amount_minor');
            $table->char('currency', 3);
            $table->foreignId('money_account_id')->nullable()->constrained();
            $table->bigInteger('account_amount_minor')->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('journal_entry_id')->nullable()->constrained();
            $table->uuid('client_request_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();
            $table->unique(['workspace_id', 'client_request_id']);
            $table->index(['debt_id', 'paid_on']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('debt_payments');
    }
};
