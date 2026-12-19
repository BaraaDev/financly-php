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
        Schema::create('recurring_rules', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->json('template');
            $table->string('frequency', 8);
            $table->unsignedSmallInteger('interval')->default(1);
            $table->date('starts_on');
            $table->string('end_mode', 12);
            $table->date('ends_on')->nullable();
            $table->unsignedSmallInteger('max_occurrences')->nullable();
            $table->string('mode', 10);
            $table->unsignedSmallInteger('occurrences_count')->default(0);
            $table->date('next_due_on')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->string('pause_reason', 40)->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['next_due_on', 'paused_at', 'finished_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('recurring_rules');
    }
};
