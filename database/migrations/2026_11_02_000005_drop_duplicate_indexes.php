<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Supprime trois index en double, chacun rendu inutile par un index restant (fiches
 * `enrichment_logs`, `public_contracts` et `sirene_entreprises` d'`audit-base.md`, remesure RB3
 * de `database/audit/remesure-b1-prod.txt`, décision D1h #293) :
 *   - `enrichment_logs_company_id_index (company_id)`, début de `idx_enrichment_company_source` ;
 *   - `public_contracts_siren_index (siren)`, début de `pc_siren_fin_modif_idx` ;
 *   - `sirene_ent_famille_dept_idx (famille, departement)`, que `sirene_ent_famille_idx` et
 *     `sirene_ent_dept_famille_idx` remplacent.
 *
 * Plans de lecture avant et après : section « Chantier B1 » des fichiers de
 * `database/audit/preuves/`.
 *
 * ⚠️ `naf:recompute-familles` recrée tout index de sa liste `INDEXES` : l'index de
 *    `sirene_entreprises` en est sorti dans la même livraison. La migration
 *    `2026_08_17_000002` le déclare encore, mais elle tourne avant celle-ci sur une base neuve.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrichment_logs', function (Blueprint $table) {
            $table->dropIndex('enrichment_logs_company_id_index');
        });

        Schema::table('public_contracts', function (Blueprint $table) {
            $table->dropIndex('public_contracts_siren_index');
        });

        Schema::table('sirene_entreprises', function (Blueprint $table) {
            $table->dropIndex('sirene_ent_famille_dept_idx');
        });
    }

    /**
     * Recrée les trois index, celui d'`enrichment_logs` d'abord : sans lui, le `down()` de la
     * migration de l'index composé (`2026_04_01_000000`) échouerait, MySQL refusant de retirer
     * le dernier index d'une clé étrangère (`company_id`).
     */
    public function down(): void
    {
        Schema::table('enrichment_logs', function (Blueprint $table) {
            $table->index('company_id', 'enrichment_logs_company_id_index');
        });

        Schema::table('public_contracts', function (Blueprint $table) {
            $table->index('siren', 'public_contracts_siren_index');
        });

        Schema::table('sirene_entreprises', function (Blueprint $table) {
            $table->index(['famille', 'departement'], 'sirene_ent_famille_dept_idx');
        });
    }
};
