<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table de staging des unités légales — Module « Entreprises actives ».
 *
 * ⚠️ Pourquoi elle existe : la première version de `sirene:import-unites-legales` cherchait
 * l'adresse du siège lot par lot (`WHERE siren IN (…)`, ~4 300 requêtes). Une SEULE de ces
 * requêtes dépassait 50 s sur `sirene_sieges` (15 M de lignes, 1,4 Go pour un buffer pool InnoDB
 * de 128 Mo) — soit plus de 30 heures d'import.
 *
 * La donnée est donc chargée ici SANS jointure (insertions séquentielles, clé primaire seule,
 * aucun index secondaire), puis `sirene_entreprises` est construite par un unique
 * `INSERT … SELECT … LEFT JOIN` server-side. Même principe que `vendeur:rebuild-potentiels`.
 *
 * Vidée à chaque import ; purgeable entre deux exécutions.
 */
return new class extends Migration
{
    public function up(): void
    {
        if ($this->tableExists('sirene_unites_stage')) {
            return;
        }

        Schema::create('sirene_unites_stage', function (Blueprint $table) {
            $table->char('siren', 9)->primary();
            $table->string('raison_sociale', 200)->nullable();
            $table->string('sigle', 60)->nullable();
            $table->char('categorie_juridique', 4)->nullable();
            $table->string('forme_juridique', 120)->nullable();
            $table->string('code_naf', 8)->nullable();
            $table->string('code_naf_25', 8)->nullable();
            $table->string('famille', 100)->nullable();
            $table->date('date_creation')->nullable();
            $table->char('tranche_effectif', 2)->nullable();
            $table->unsignedInteger('effectif_approx')->nullable();
            $table->unsignedSmallInteger('annee_effectif')->nullable();
            $table->char('categorie_entreprise', 3)->nullable();
            $table->boolean('est_employeur')->default(false);
            $table->boolean('economie_sociale')->default(false);
            $table->boolean('societe_mission')->default(false);
            $table->char('nic_siege', 5)->nullable();
            $table->date('date_derniere_maj')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sirene_unites_stage');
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
