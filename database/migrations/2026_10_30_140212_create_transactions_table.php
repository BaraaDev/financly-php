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
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 8);
            $table->date('occurred_on');
            $table->bigInteger('amount_minor');
            $table->char('currency', 3);
            $table->foreignId('money_account_id')->constrained();
            $table->foreignId('to_money_account_id')->nullable()->constrained('money_accounts');
            $table->bigInteger('to_amount_minor')->nullable();
            $table->char('to_currency', 3)->nullable();
            $table->foreignId('category_id')->nullable()->constrained();
            $table->foreignId('party_id')->nullable()->constrained();
            $table->string('description', 160);
            $table->text('note')->nullable();
            $table->decimal('rate', 20, 10);
            $table->bigInteger('base_amount_minor');
            $table->char('base_currency', 3);
            $table->foreignId('journal_entry_id')->nullable()->constrained();
            $table->foreignId('recurring_rule_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('client_request_id')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->unsignedTinyInteger('attachments_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();
            $table->foreign('currency')->references('code')->on('currencies');
            $table->unique(['workspace_id', 'client_request_id']);
            $table->index(['workspace_id', 'occurred_on', 'id']);
            $table->index(['workspace_id', 'kind', 'occurred_on']);
            $table->index(['workspace_id', 'money_account_id', 'occurred_on']);
            $table->index(['workspace_id', 'to_money_account_id', 'occurred_on']);
            $table->index(['workspace_id', 'category_id', 'occurred_on']);
            $table->index(['workspace_id', 'party_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
