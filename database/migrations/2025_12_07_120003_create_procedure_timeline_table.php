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
        Schema::create('procedure_timeline', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');

            // Type de procédure
            $table->enum('procedure_type', [
                'sauvegarde',
                'redressement',
                'liquidation'
            ])->nullable();

            // Type d'événement dans la procédure
            $table->enum('event_type', [
                'judgment_date',          // Date du jugement initial
                'appointment_date',       // Nomination syndic/liquidateur
                'administrator_change',   // Changement d'administrateur
                'closing_date',          // Clôture de la procédure
                'continuation_decision', // Décision de continuation
                'asset_sale',            // Vente d'actifs
                'distribution_date',     // Distribution aux créanciers
                'other'
            ]);

            // Date de l'événement
            $table->date('event_date');

            // Détails de l'événement
            $table->text('details')->nullable();

            // Lien vers un administrateur si applicable
            $table->foreignId('related_officer_id')->nullable()->constrained('company_officers')->onDelete('set null');

            // Métadonnées
            $table->string('source')->nullable(); // bodacc, legifrance, boamp
            $table->text('source_url')->nullable();

            $table->timestamps();

            // Index pour performances
            $table->index('company_id');
            $table->index('event_date');
            $table->index('event_type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('procedure_timeline');
    }
};
