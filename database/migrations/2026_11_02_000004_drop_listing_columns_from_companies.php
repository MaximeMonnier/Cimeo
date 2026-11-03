<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Supprime de `companies` les cinq colonnes `listing_*` et leur index, copies de la table
 * `listings` que ni écran ni commande ne lisait (fiche `companies` d'`audit-base.md`, remesure
 * RB2 et RB3 de `database/audit/remesure-b1-prod.txt`, décision D1h #293).
 *
 * L'index part par un premier `Schema::table`, les colonnes par un second, sans autre
 * changement : MySQL 8.4 les supprime alors en place (INSTANT), sans reconstruire `companies`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropIndex('companies_listing_detected_idx');
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn([
                'listing_source',
                'listing_url',
                'listing_detected_at',
                'listing_prix_demande',
                'listing_motif',
            ]);
        });
    }

    /**
     * Recrée les colonnes, vides, au type et à la place de leur migration de création
     * (`2026_05_24_000002`), avec leur index.
     */
    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('listing_source', 50)->nullable()->after('inpi_enriched_at');
            $table->text('listing_url')->nullable()->after('listing_source');
            $table->timestamp('listing_detected_at')->nullable()->after('listing_url');
            $table->unsignedBigInteger('listing_prix_demande')->nullable()->after('listing_detected_at');
            $table->string('listing_motif', 200)->nullable()->after('listing_prix_demande');

            $table->index('listing_detected_at', 'companies_listing_detected_idx');
        });
    }
};
