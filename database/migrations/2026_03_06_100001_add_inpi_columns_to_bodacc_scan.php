<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ajoute les colonnes INPI (Registre National des Entreprises) à la table bodacc_scan.
 *
 * Source : https://registre-national-entreprises.inpi.fr/api/companies/{siren}
 * Auth   : JWT Bearer (POST /api/sso/login, TTL 24h)
 * Quota  : 10 000 appels/jour (API + IHM confondus)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bodacc_scan', function (Blueprint $table) {
            // Capital social (entier en euros)
            $table->unsignedBigInteger('capital_social')->nullable()->after('sirene_raw');
            $table->string('devise_capital', 10)->nullable()->default('EUR')->after('capital_social');

            // Dirigeant principal (premier pouvoir actif)
            $table->string('nom_dirigeant', 255)->nullable()->after('devise_capital');
            $table->string('fonction_dirigeant', 100)->nullable()->after('nom_dirigeant');

            // Forme juridique selon le RNE (code ex: "5410"=SAS, "5499"=SARL)
            $table->string('forme_juridique_inpi', 10)->nullable()->after('fonction_dirigeant');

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
        Schema::table('bodacc_scan', function (Blueprint $table) {
            $table->dropIndex(['inpi_enriched_at']);
            $table->dropColumn([
                'capital_social',
                'devise_capital',
                'nom_dirigeant',
                'fonction_dirigeant',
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
