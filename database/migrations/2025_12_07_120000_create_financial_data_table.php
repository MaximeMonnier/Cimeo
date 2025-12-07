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
        Schema::create('financial_data', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');

            // Données brutes du bilan
            $table->date('fiscal_year_end'); // Fin exercice fiscal
            $table->bigInteger('revenue')->nullable(); // CA net
            $table->bigInteger('gross_profit')->nullable(); // Résultat brut
            $table->bigInteger('ebitda')->nullable(); // EBITDA
            $table->bigInteger('profit')->nullable(); // Résultat net
            $table->bigInteger('total_assets')->nullable(); // Actif total
            $table->bigInteger('total_liabilities')->nullable(); // Passif total
            $table->bigInteger('equity')->nullable(); // Capitaux propres
            $table->integer('employees')->nullable(); // Nombre d'employés

            // Ratios calculés automatiquement
            $table->decimal('debt_ratio', 5, 2)->nullable(); // Passif/Actif
            $table->decimal('liquidity_ratio', 5, 2)->nullable(); // Actif circulant/Passif
            $table->decimal('profitability_ratio', 5, 2)->nullable(); // Profit/Revenu
            $table->decimal('solvency_ratio', 5, 2)->nullable(); // Equity/Assets

            // Tendances (variation année N vs N-1)
            $table->decimal('revenue_trend', 6, 2)->nullable(); // % YoY
            $table->decimal('profit_trend', 6, 2)->nullable(); // % YoY

            // Métadonnées
            $table->string('source')->nullable(); // pappers, infogreffe, autre
            $table->text('source_url')->nullable();
            $table->timestamps();

            // Index pour performances
            $table->index('company_id');
            $table->index('fiscal_year_end');
            $table->unique(['company_id', 'fiscal_year_end']); // Un seul bilan par année
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('financial_data');
    }
};
