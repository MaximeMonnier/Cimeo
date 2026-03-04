<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Renomme bodacc_scan_2025 → bodacc_scan et ajoute la colonne scan_year.
 * Tous les enregistrements existants reçoivent scan_year = 2025.
 * La contrainte unique intègre désormais scan_year pour permettre les données multi-années.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. Renommer la table
        Schema::rename('bodacc_scan_2025', 'bodacc_scan');

        Schema::table('bodacc_scan', function (Blueprint $table) {
            // 2. Ajouter la colonne scan_year (après 'id')
            $table->smallInteger('scan_year')->unsigned()->default(2025)->after('id')->index();
        });

        // 3. Les enregistrements existants ont déjà scan_year = 2025 via le DEFAULT,
        //    mais on le force explicitement pour être sûr.
        DB::table('bodacc_scan')->update(['scan_year' => 2025]);

        // 4. Remplacer l'ancien UNIQUE (nom conservé après rename de table)
        DB::statement('ALTER TABLE bodacc_scan DROP INDEX bodacc_scan_2025_siren_type_annonce_date_publication_unique');
        DB::statement('ALTER TABLE bodacc_scan ADD UNIQUE KEY bodacc_scan_siren_type_annonce_date_publication_scan_year_unique (siren, type_annonce, date_publication, scan_year)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE bodacc_scan DROP INDEX bodacc_scan_siren_type_annonce_date_publication_scan_year_unique');
        DB::statement('ALTER TABLE bodacc_scan ADD UNIQUE KEY bodacc_scan_2025_siren_type_annonce_date_publication_unique (siren, type_annonce, date_publication)');

        Schema::table('bodacc_scan', function (Blueprint $table) {
            $table->dropIndex('bodacc_scan_scan_year_index');
            $table->dropColumn('scan_year');
        });

        Schema::rename('bodacc_scan', 'bodacc_scan_2025');
    }
};
