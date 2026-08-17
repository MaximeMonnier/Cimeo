<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Module « Entreprises actives » — table de référence du marché actif.
 *
 * Source : fichiers stock SIRENE (INSEE, Licence Ouverte 2.0), republiés mensuellement.
 *   - StockUniteLegale   → identité (dénomination, forme juridique, NAF, création, effectif)
 *   - StockEtablissement → adresse du siège (commune, code postal, département)
 *
 * Périmètre par défaut : sociétés commerciales actives et diffusibles (~4,3 M de lignes). C'est un
 * paramètre de la commande d'import (`--perimetre`), pas une contrainte de schéma — l'élargir ne
 * demande aucune migration.
 *
 * ⚠️ Nommage calé sur la SOURCE (`sirene_…`) et non sur le module : renommer le module ne doit
 *    pas toucher la base.
 *
 * Deux tables : `sirene_entreprises` (lue par les pages) et `sirene_sieges` (staging alimenté par
 * l'import des établissements, puis consommé par la jointure server-side — même rôle que
 * `bodacc_sync_queue`, ADR-003). Le staging est conservé entre deux imports : il permet de rebâtir
 * sur un autre `--perimetre` sans relire les 44 M de lignes d'établissements.
 *
 * Stratégie d'indexation (PATTERNS.md §6) :
 *   – tri PAR DÉFAUT `date_creation DESC` → index `(date_creation, siren)` et AUCUNE garde
 *     « valeurs manquantes en fin » en tête d'ORDER BY, qui le rendrait inutilisable (Technique 6) ;
 *   – tri par nom = action explicite → filesort accepté, pas d'index dédié (~2 Go pour un gain nul
 *     dès qu'une garde est posée) ;
 *   – filtres secteur/département → composites dans les deux ordres, les deux étant indépendamment
 *     optionnels.
 *
 * Migration idempotente : garde d'existence sur chaque table.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! $this->tableExists('sirene_entreprises')) {
            Schema::create('sirene_entreprises', function (Blueprint $table) {
                $table->id();
                $table->char('siren', 9)->unique();

                // Identité légale (StockUniteLegale)
                $table->string('raison_sociale', 200)->nullable();
                $table->string('sigle', 60)->nullable();
                $table->char('categorie_juridique', 4)->nullable();   // code INSEE brut
                $table->string('forme_juridique', 120)->nullable();   // libellé résolu à l'import
                $table->string('code_naf', 8)->nullable();
                $table->string('code_naf_25', 8)->nullable();         // nomenclature NAF 2025
                $table->string('famille', 100)->nullable();           // NafService — figée à l'import
                $table->date('date_creation')->nullable();

                // Effectif : on conserve le CODE de tranche INSEE *et* une valeur numérique
                // approchée. Ne jamais caster le code en nombre de salariés (le code « 12 »
                // signifie « 20 à 49 »), cf. App\Support\TrancheEffectif.
                $table->char('tranche_effectif', 2)->nullable();
                $table->unsignedInteger('effectif_approx')->nullable();
                $table->unsignedSmallInteger('annee_effectif')->nullable();

                $table->char('categorie_entreprise', 3)->nullable();  // PME / ETI / GE
                $table->boolean('est_employeur')->default(false);
                $table->boolean('economie_sociale')->default(false);
                $table->boolean('societe_mission')->default(false);
                $table->char('nic_siege', 5)->nullable();
                $table->date('date_derniere_maj')->nullable();

                // Siège (StockEtablissement, via la table de staging)
                $table->char('siret', 14)->nullable();
                $table->string('adresse', 200)->nullable();
                $table->string('code_postal', 10)->nullable();
                $table->string('ville', 120)->nullable();
                $table->char('code_commune', 5)->nullable();
                $table->string('departement', 3)->nullable();         // code INSEE : 01-95, 2A, 2B, 971-988
                $table->string('enseigne', 150)->nullable();

                $table->timestamp('imported_at')->nullable();

                // Index
                $table->index(['date_creation', 'siren'], 'sirene_ent_creation_siren_idx'); // tri par défaut
                $table->index(['departement', 'famille'], 'sirene_ent_dept_famille_idx');
                $table->index(['famille', 'departement'], 'sirene_ent_famille_dept_idx');
                $table->index('code_naf', 'sirene_ent_naf_idx');
                $table->index('effectif_approx', 'sirene_ent_effectif_idx');
            });
        }

        if (! $this->tableExists('sirene_sieges')) {
            Schema::create('sirene_sieges', function (Blueprint $table) {
                // Staging : alimentée par sirene:import-etablissements, lue par lookup
                // lors de sirene:import-unites-legales. PK seule — aucun index secondaire,
                // les écritures massives (un siège par SIREN, ~30 M de lignes) doivent rester rapides.
                $table->char('siren', 9)->primary();
                $table->char('siret', 14)->nullable();
                $table->string('adresse', 200)->nullable();
                $table->string('code_postal', 10)->nullable();
                $table->string('ville', 120)->nullable();
                $table->char('code_commune', 5)->nullable();
                $table->string('departement', 3)->nullable();
                $table->string('enseigne', 150)->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sirene_sieges');
        Schema::dropIfExists('sirene_entreprises');
    }

    private function tableExists(string $table): bool
    {
        if (DB::getDriverName() !== 'mysql') {
            return Schema::hasTable($table);
        }

        return DB::table('information_schema.tables')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->exists();
    }
};
