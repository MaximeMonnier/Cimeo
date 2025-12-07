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
        Schema::create('valuation_inputs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');

            // Année fiscale de référence
            $table->integer('fiscal_year');

            // Multiples du secteur (INSEE)
            $table->string('sector_code')->nullable(); // Code NAF
            $table->string('sector_name')->nullable();

            $table->decimal('ev_revenue_multiple', 8, 2)->nullable(); // Multiple CA
            $table->decimal('ev_ebitda_multiple', 8, 2)->nullable(); // Multiple EBITDA
            $table->decimal('pe_ratio', 8, 2)->nullable(); // Price/Earnings

            // Valorisations calculées (en euros)
            $table->bigInteger('value_revenue_based')->nullable(); // Valorisation basée sur CA
            $table->bigInteger('value_ebitda_based')->nullable(); // Valorisation basée sur EBITDA
            $table->bigInteger('value_net_income_based')->nullable(); // Valorisation basée sur résultat net
            $table->bigInteger('value_average')->nullable(); // Moyenne des 3 méthodes

            // Métadonnées
            $table->string('calculation_method')->nullable();
            $table->decimal('confidence', 3, 2)->default(0.50); // Confiance dans la valorisation
            $table->string('source')->nullable(); // pappers, insee
            $table->timestamp('last_updated')->nullable();

            $table->timestamps();

            // Index pour performances
            $table->index('company_id');
            $table->index('fiscal_year');
            $table->unique(['company_id', 'fiscal_year']); // Une valorisation par année
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('valuation_inputs');
    }
};
