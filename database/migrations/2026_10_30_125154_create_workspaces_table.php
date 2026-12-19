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
        Schema::create('workspaces', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->string('type', 16);
            $table->string('name', 120);
            $table->char('base_currency', 3);
            $table->foreignId('owner_id')->constrained('users');
            $table->string('personal_owner_key')->nullable()->unique();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->foreign('base_currency')->references('code')->on('currencies');
            $table->index('owner_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('workspaces');
    }
};
