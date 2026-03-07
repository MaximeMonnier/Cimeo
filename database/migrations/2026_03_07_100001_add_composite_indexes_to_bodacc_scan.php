<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ajoute des index composites sur bodacc_scan pour accélérer les requêtes
 * de stats et du graphique mensuel du module Cessions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bodacc_scan', function (Blueprint $table) {
            // Accélère la requête stats : WHERE scan_year = X, SUM CASE WHEN type_annonce
            $table->index(['scan_year', 'type_annonce'], 'bodacc_scan_year_type_idx');

            // Accélère le GROUP BY mensuel : WHERE scan_year = X, GROUP BY MONTH(date_publication)
            $table->index(['scan_year', 'date_publication'], 'bodacc_scan_year_date_idx');
        });
    }

    public function down(): void
    {
        Schema::table('bodacc_scan', function (Blueprint $table) {
            $table->dropIndex('bodacc_scan_year_type_idx');
            $table->dropIndex('bodacc_scan_year_date_idx');
        });
    }
};
