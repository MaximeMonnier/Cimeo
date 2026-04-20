<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Index couvrant pour les requêtes du Module Vendeur.
 *
 * getVendeursPotentiels() filtre sur (type_annonce, scan_year, date_publication).
 * La sous-requête cession_fonds utilise (type_annonce, scan_year, siren) — index couvrant
 * qui permet un index-only scan sur la sous-requête LEFT JOIN IS NULL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bodacc_scan', function (Blueprint $table) {
            // Sous-requête cessions dans getVendeursPotentiels : WHERE type_annonce='cession_fonds'
            // AND scan_year IN (...) SELECT DISTINCT siren — index couvrant (scan_year déjà en tête)
            $table->index(['scan_year', 'type_annonce', 'siren'], 'bodacc_scan_year_type_siren_idx');

            // Requête principale modifications : WHERE scan_year IN (...) AND type_annonce='modification'
            // AND date_publication >= ... — étend bodacc_scan_year_type_idx avec date_publication
            $table->index(['scan_year', 'type_annonce', 'date_publication'], 'bodacc_scan_year_type_date_idx');
        });
    }

    public function down(): void
    {
        Schema::table('bodacc_scan', function (Blueprint $table) {
            $table->dropIndex('bodacc_scan_year_type_siren_idx');
            $table->dropIndex('bodacc_scan_year_type_date_idx');
        });
    }
};
