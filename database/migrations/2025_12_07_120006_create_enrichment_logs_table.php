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
        Schema::create('enrichment_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');

            // Source d'enrichissement
            $table->string('source_type'); // pappers, infogreffe, legifrance, boamp, annuaire

            // Statut de l'enrichissement
            $table->enum('status', ['success', 'failed', 'partial'])->default('success');

            // Statistiques
            $table->integer('records_added')->default(0);
            $table->integer('records_updated')->default(0);
            $table->integer('records_deleted')->default(0);

            // Erreur éventuelle
            $table->text('error_message')->nullable();

            // Performance
            $table->integer('duration_ms')->nullable(); // Durée en millisecondes

            $table->timestamp('created_at')->useCurrent();

            // Index pour performances
            $table->index('company_id');
            $table->index('source_type');
            $table->index('status');
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('enrichment_logs');
    }
};
