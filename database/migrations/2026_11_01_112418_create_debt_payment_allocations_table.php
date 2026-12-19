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
        Schema::create('debt_payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('debt_payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('debt_installment_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('principal_minor')->default(0);
            $table->bigInteger('interest_minor')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('debt_payment_allocations');
    }
};
