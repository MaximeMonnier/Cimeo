<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bodacc_scan', function (Blueprint $table) {
            // Couverture NAF par année (buildCoverage)
            $table->index(['scan_year', 'code_naf'], 'bodacc_scan_year_naf_idx');
            // Comptages enrichissement (buildCoverage)
            $table->index('enriched_at',    'bodacc_scan_enriched_at_idx');
            $table->index('capital_social', 'bodacc_scan_capital_social_idx');
            $table->index('nom_dirigeant',  'bodacc_scan_nom_dirigeant_idx');
        });
    }

    public function down(): void
    {
        Schema::table('bodacc_scan', function (Blueprint $table) {
            $table->dropIndex('bodacc_scan_year_naf_idx');
            $table->dropIndex('bodacc_scan_enriched_at_idx');
            $table->dropIndex('bodacc_scan_capital_social_idx');
            $table->dropIndex('bodacc_scan_nom_dirigeant_idx');
        });
    }
};
