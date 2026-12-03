<?php

use App\Models\CompanyValuation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Une entreprise sans aucune base (ni comptes ni effectif) est « non estimable » (ADR-016) : sa fourchette est vide,
 * non un zéro qui se lirait comme une valeur. Les trois bornes deviennent facultatives.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_valuations', function (Blueprint $table): void {
            $table->bigInteger('valuation_min')->nullable()->comment('Valorisation minimale en euros')->change();
            $table->bigInteger('valuation_median')->nullable()->comment('Valorisation médiane en euros')->change();
            $table->bigInteger('valuation_max')->nullable()->comment('Valorisation maximale en euros')->change();
        });
    }

    public function down(): void
    {
        CompanyValuation::query()->whereNull('valuation_median')->delete();

        Schema::table('company_valuations', function (Blueprint $table): void {
            $table->bigInteger('valuation_min')->nullable(false)->comment('Valorisation minimale en euros')->change();
            $table->bigInteger('valuation_median')->nullable(false)->comment('Valorisation médiane en euros')->change();
            $table->bigInteger('valuation_max')->nullable(false)->comment('Valorisation maximale en euros')->change();
        });
    }
};
