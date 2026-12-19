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
        Schema::create('exchange_rate_fetches', function (Blueprint $table) {
            $table->id();
            $table->string('status', 10);
            $table->timestamp('source_updated_at')->nullable();
            $table->unsignedInteger('rates_saved')->default(0);
            $table->string('error', 500)->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('exchange_rate_fetches');
    }
};
