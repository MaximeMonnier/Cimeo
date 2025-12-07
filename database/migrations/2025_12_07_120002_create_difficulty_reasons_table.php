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
        Schema::create('difficulty_reasons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');

            // Type de difficulté identifiée
            $table->enum('reason', [
                'insolvency',        // Insolvabilité
                'liquidity_crisis',  // Crise de trésorerie
                'market_loss',       // Perte de marché
                'competition',       // Concurrence accrue
                'mismanagement',     // Mauvaise gestion
                'debt_burden',       // Endettement excessif
                'structural',        // Problème structurel
                'external_shock',    // Choc externe (COVID, crise, etc.)
                'other'              // Autre raison
            ]);

            // Niveau de confiance de la détection (0.0 à 1.0)
            $table->decimal('confidence', 3, 2)->default(1.00);

            // Source de la détection
            $table->string('source_type')->nullable(); // judgment, boamp, analysis
            $table->text('source_url')->nullable();
            $table->text('source_excerpt')->nullable(); // Citation du document source

            // Date de détection/constat
            $table->date('detected_date')->nullable();

            $table->timestamps();

            // Index pour performances
            $table->index('company_id');
            $table->index('reason');
            $table->index('detected_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('difficulty_reasons');
    }
};
