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
        Schema::create('company_valuations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');

            // Valorisations calculées
            $table->bigInteger('valuation_min')->comment('Valorisation minimale en euros');
            $table->bigInteger('valuation_median')->comment('Valorisation médiane en euros');
            $table->bigInteger('valuation_max')->comment('Valorisation maximale en euros');

            // Métadonnées
            $table->string('confidence')->comment('Niveau de confiance: low, medium, high');
            $table->json('methods_used')->comment('Liste des méthodes utilisées');
            $table->text('explanation')->nullable()->comment('Explication du calcul');
            $table->json('details')->nullable()->comment('Détails des calculs par méthode');

            $table->timestamp('calculated_at')->comment('Date du calcul');
            $table->timestamps();

            // Index pour performance
            $table->index('company_id');
            $table->index('valuation_median');
            $table->index('confidence');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('company_valuations');
    }
};
