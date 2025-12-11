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
        Schema::create('favorites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->string('session_id')->nullable(); // Pour l'instant, pas d'auth
            $table->text('notes')->nullable(); // Notes personnelles sur l'opportunité
            $table->timestamps();

            $table->index('company_id');
            $table->index('session_id');
            $table->unique(['company_id', 'session_id']); // Un seul favori par entreprise et session
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('favorites');
    }
};
