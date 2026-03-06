<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ajoute les colonnes INPI à la table companies.
 *
 * Note : `capital` et `legal_form` existent déjà.
 * INPI met à jour ces colonnes natives si elles sont null.
 * Les colonnes nouvelles sont spécifiques à l'INPI.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            // Forme juridique RNE (code ex: "5410"=SAS, "5499"=SARL) — distinct de legal_form (libellé Pappers)
            $table->string('forme_juridique_inpi', 10)->nullable()->after('legal_form');

            // Statistiques établissements/représentants
            $table->unsignedTinyInteger('nb_etablissements')->nullable()->after('forme_juridique_inpi');
            $table->unsignedTinyInteger('nb_representants')->nullable()->after('nb_etablissements');

            // Bilans PDF disponibles dans les pièces jointes INPI
            $table->boolean('inpi_has_bilans_pdf')->nullable()->default(false)->after('nb_representants');

            // Payload brut formality (pour débogage futur)
            $table->json('inpi_raw')->nullable()->after('inpi_has_bilans_pdf');

            // Timestamp d'enrichissement (index pour reprise)
            $table->timestamp('inpi_enriched_at')->nullable()->after('inpi_raw');
            $table->index('inpi_enriched_at');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropIndex(['inpi_enriched_at']);
            $table->dropColumn([
                'forme_juridique_inpi',
                'nb_etablissements',
                'nb_representants',
                'inpi_has_bilans_pdf',
                'inpi_raw',
                'inpi_enriched_at',
            ]);
        });
    }
};
