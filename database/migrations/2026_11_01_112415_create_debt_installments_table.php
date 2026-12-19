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
        Schema::create('debt_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('debt_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->date('due_on');
            $table->bigInteger('principal_minor');
            $table->bigInteger('interest_minor')->default(0);
            $table->bigInteger('paid_principal_minor')->default(0);
            $table->bigInteger('paid_interest_minor')->default(0);
            $table->bigInteger('forgiven_minor')->default(0);
            $table->timestamp('rescheduled_at')->nullable();
            $table->timestamps();
            $table->index(['debt_id', 'rescheduled_at', 'due_on']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('debt_installments');
    }
};
