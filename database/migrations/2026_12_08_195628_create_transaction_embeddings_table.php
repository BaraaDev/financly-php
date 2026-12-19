<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Only PostgreSQL has the vector type; elsewhere (the SQLite test database) the vector is kept as text.
     */
    public function up(): void
    {
        $usesPostgres = Schema::getConnection()->getDriverName() === 'pgsql';

        if ($usesPostgres) {
            Schema::ensureVectorExtensionExists();
        }

        Schema::create('transaction_embeddings', function (Blueprint $table) use ($usesPostgres) {
            $table->id();
            $table->foreignId('transaction_id')->unique()->constrained()->cascadeOnDelete();
            $usesPostgres ? $table->vector('embedding', dimensions: 1024) : $table->text('embedding');
            $table->string('content_hash', 64);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transaction_embeddings');
    }
};
