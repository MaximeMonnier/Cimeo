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
        Schema::create('company_officers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');

            // Informations du dirigeant/administrateur
            $table->string('name'); // Nom complet
            $table->string('role'); // PDG, Président, Admin, Liquidateur, etc.
            $table->enum('role_type', [
                'executive',  // PDG, DG, Directeur
                'board',      // Administrateur, CA
                'officer',    // Liquidateur, Syndic, Mandataire
                'legal'       // Juge, Mandataire judiciaire
            ])->default('executive');

            // Dates de mandat
            $table->date('appointment_date')->nullable(); // Date de nomination
            $table->date('removal_date')->nullable(); // Date de fin (si applicable)

            // Type de personne
            $table->enum('type', ['pp', 'pm'])->default('pp'); // Personne physique ou morale

            // Métadonnées
            $table->string('source')->nullable(); // pappers, legifrance, boamp
            $table->text('source_url')->nullable();
            $table->timestamps();

            // Index pour performances
            $table->index('company_id');
            $table->index(['company_id', 'role_type']);
            $table->index('appointment_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('company_officers');
    }
};
