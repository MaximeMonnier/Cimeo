<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Une ligne par annonce du registre, clé `annonce_id` (ADR-012) : l'ancien unique fondait deux
 * annonces d'un SIREN parues le même jour. Ses quatre colonnes restent indexées, sans unicité :
 * les lectures des vendeurs et des cessions s'en servent, parfois comme index couvrant
 * (`database/audit/explain-bodacc-scan-unique.txt`).
 *
 * `down()` échoue si deux annonces d'un SIREN parues le même jour ont déjà été écrites.
 */
return new class extends Migration
{
    private const COLONNES_DE_L_ANCIEN_UNIQUE = ['siren', 'type_annonce', 'date_publication', 'scan_year'];

    public function up(): void
    {
        Schema::table('bodacc_scan', function (Blueprint $table): void {
            $table->index(self::COLONNES_DE_L_ANCIEN_UNIQUE, 'bodacc_scan_siren_type_annonce_date_publication_scan_year_index');
            $table->dropUnique('bodacc_scan_siren_type_annonce_date_publication_scan_year_unique');
            $table->unique('annonce_id', 'bodacc_scan_annonce_id_unique');
            $table->dropIndex('bodacc_scan_annonce_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('bodacc_scan', function (Blueprint $table): void {
            $table->index('annonce_id', 'bodacc_scan_annonce_id_index');
            $table->dropUnique('bodacc_scan_annonce_id_unique');
            $table->unique(self::COLONNES_DE_L_ANCIEN_UNIQUE, 'bodacc_scan_siren_type_annonce_date_publication_scan_year_unique');
            $table->dropIndex('bodacc_scan_siren_type_annonce_date_publication_scan_year_index');
        });
    }
};
