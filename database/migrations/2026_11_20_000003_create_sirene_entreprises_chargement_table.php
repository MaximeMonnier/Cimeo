<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table jumelle du stock des entreprises actives (ADR-013) : le chargement mensuel la remplit,
 * puis l'échange avec `sirene_entreprises` par trois renommages. Elle a donc les colonnes et les
 * index du stock, noms d'index compris : ceux-ci passent d'une table à l'autre à chaque échange.
 * Des noms d'index identiques sur deux tables ne valent que sous MySQL : la migration vers
 * PostgreSQL (#348, ADR-009) les renommera.
 *
 * `sirene_sieges` reçoit le caractère employeur du siège (`caractereEmployeurEtablissement`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sirene_entreprises_chargement', function (Blueprint $table) {
            $table->id();
            $table->char('siren', 9);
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
            $table->char('siret', 14)->nullable();
            $table->string('adresse', 200)->nullable();
            $table->string('code_postal', 10)->nullable();
            $table->string('ville', 120)->nullable();
            $table->char('code_commune', 5)->nullable();
            $table->string('departement', 3)->nullable();
            $table->string('enseigne', 150)->nullable();
            $table->timestamp('imported_at')->nullable();

            $table->unique('siren', 'sirene_entreprises_siren_unique');
            $table->index('code_naf', 'sirene_ent_naf_idx');
            $table->index('effectif_approx', 'sirene_ent_effectif_idx');
            $table->index('date_creation', 'sirene_ent_creation_idx');
            $table->index('raison_sociale', 'sirene_ent_raison_idx');
            $table->index(['categorie_entreprise', 'date_creation'], 'sirene_ent_categorie_creation_idx');
            $table->index('famille', 'sirene_ent_famille_idx');
            $table->index(['departement', 'famille'], 'sirene_ent_dept_famille_idx');
        });

        Schema::table('sirene_sieges', function (Blueprint $table) {
            $table->boolean('employeur')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('sirene_sieges', function (Blueprint $table) {
            $table->dropColumn('employeur');
        });

        Schema::dropIfExists('sirene_entreprises_chargement');
    }
};
