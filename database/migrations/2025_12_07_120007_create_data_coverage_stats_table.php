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
        Schema::create('data_coverage_stats', function (Blueprint $table) {
            $table->id();

            // Total général
            $table->integer('total_companies')->default(0);

            // Couverture par source
            $table->integer('pappers_count')->default(0);
            $table->integer('infogreffe_count')->default(0);
            $table->integer('legifrance_count')->default(0);
            $table->integer('boamp_count')->default(0);
            $table->integer('annuaire_count')->default(0);

            // Couverture par type de données
            $table->integer('with_financials')->default(0);
            $table->integer('with_officers')->default(0);
            $table->integer('with_difficulties')->default(0);
            $table->integer('with_timeline')->default(0);
            $table->integer('with_valuation')->default(0);

            // Pourcentages calculés (pour faciliter l'affichage)
            $table->decimal('financial_coverage', 5, 2)->default(0.00);
            $table->decimal('officer_coverage', 5, 2)->default(0.00);
            $table->decimal('difficulty_coverage', 5, 2)->default(0.00);
            $table->decimal('timeline_coverage', 5, 2)->default(0.00);
            $table->decimal('valuation_coverage', 5, 2)->default(0.00);
            $table->decimal('overall_coverage', 5, 2)->default(0.00); // Moyenne générale

            // Métadonnées
            $table->timestamp('calculated_at')->useCurrent();
            $table->timestamp('created_at')->useCurrent();

            // Index pour performances
            $table->index('calculated_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('data_coverage_stats');
    }
};
