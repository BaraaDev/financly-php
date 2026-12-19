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
        Schema::create('debts', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 10);
            $table->foreignId('party_id')->constrained();
            $table->string('title', 120);
            $table->bigInteger('principal_minor');
            $table->char('currency', 3);
            $table->date('started_on');
            $table->date('due_on')->nullable();
            $table->string('reason', 160)->nullable();
            $table->string('repayment_method', 160)->nullable();
            $table->text('notes')->nullable();
            $table->string('origin', 20);
            $table->foreignId('money_account_id')->nullable()->constrained();
            $table->bigInteger('account_amount_minor')->nullable();
            $table->string('interest_model', 12)->default('none');
            $table->string('interest_method', 20)->nullable();
            $table->string('rate_period', 10)->nullable();
            $table->decimal('interest_rate', 9, 6)->nullable();
            $table->bigInteger('interest_amount_minor')->nullable();
            $table->string('frequency', 10)->nullable();
            $table->foreignId('journal_entry_id')->nullable()->constrained();
            $table->string('closed_reason', 12)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->uuid('client_request_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();
            $table->foreign('currency')->references('code')->on('currencies');
            $table->unique(['workspace_id', 'client_request_id']);
            $table->index(['workspace_id', 'direction', 'closed_reason']);
            $table->index(['workspace_id', 'party_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('debts');
    }
};
