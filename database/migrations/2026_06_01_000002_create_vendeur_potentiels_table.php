<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table de stats précalculées « vendeur_potentiels » (OPTIMISATION.md §10/§11 — OPT-V1 + OPT-V2).
 *
 * 1 ligne par vendeur potentiel (même population que `vendeur_scores` : SIREN avec
 * `type_annonce='modification'` sur 24 mois, hors cédants). Dénormalise tous les attributs
 * statiques par SIREN — famille NAF, département, âge dirigeant, score vendeur, types de signaux,
 * flags de signaux — calculés UNE fois par la commande `vendeur:rebuild-potentiels` (chaînée après
 * `vendeur:calculate-scores`, cron 00h30 ; rebuild à 00h45). Les pages « Vendeurs » et « Analyse » ne font plus
 * que des `SELECT … WHERE … GROUP BY` triviaux sur cette table (177k lignes) :
 *   - page Vendeurs : ~60 s cold → < 150 ms
 *   - page Analyse  : ~158 s cold → < 200 ms
 *
 * Migration idempotente : garde d'existence sur la table.
 */
return new class extends Migration
{
    public function up(): void
    {
        if ($this->tableExists('vendeur_potentiels')) {
            return;
        }

        Schema::create('vendeur_potentiels', function (Blueprint $table) {
            $table->id();
            $table->char('siren', 9)->unique();

            // Identité légale
            $table->string('raison_sociale')->nullable();
            $table->string('code_naf', 12)->nullable();
            $table->string('famille', 100)->nullable();      // NafService::buildFamilleSQL (figé au rebuild)
            $table->char('code_postal', 2)->nullable();        // LEFT(code_postal, 2) — dropdown / filtre / affichage
            $table->string('departement_carte', 3)->nullable(); // DOM-TOM aware (97x/98x) — carte uniquement

            // Dirigeant
            $table->string('date_naissance_dirigeant', 7)->nullable(); // "YYYY-MM"
            $table->unsignedSmallInteger('age_dirigeant')->nullable();  // dérivé (indexable pour le filtre d'âge)
            $table->string('nom_dirigeant')->nullable();
            $table->string('fonction_dirigeant')->nullable();

            // Signaux
            $table->unsignedInteger('nb_signaux')->default(0);
            $table->date('dernier_signal')->nullable();
            $table->string('types_signaux')->nullable();        // GROUP_CONCAT figé au rebuild
            $table->boolean('signal_direction')->default(false);
            $table->boolean('signal_capital')->default(false);
            $table->boolean('signal_siege')->default(false);
            $table->boolean('en_dissolution')->default(false);

            // Croisement companies / scoring / valorisation
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('health_status', 50)->nullable();
            $table->integer('effectifs')->nullable();
            $table->unsignedTinyInteger('opportunity_score')->nullable();
            $table->string('opportunity_level', 20)->nullable();
            $table->unsignedTinyInteger('vendeur_score')->nullable();
            $table->string('vendeur_level', 20)->nullable();
            $table->string('vendeur_confidence', 10)->nullable();
            $table->decimal('valuation_median', 15, 2)->nullable();

            // Annonces de cession officielles
            $table->boolean('has_active_listing')->default(false);   // toute source active
            $table->boolean('has_official_listing')->default(false); // jal / greffe actif (Analyse Q7)

            $table->timestamp('rebuilt_at')->nullable();

            // Index alignés sur les tris / filtres exposés (écritures only au rebuild → coût négligeable)
            $table->index('famille');
            $table->index('code_postal');
            $table->index('departement_carte');
            $table->index('nb_signaux');
            $table->index('dernier_signal');
            $table->index('age_dirigeant');
            $table->index('vendeur_score');
            $table->index('vendeur_level');
            $table->index('opportunity_score');
            $table->index('has_active_listing');
            $table->index('has_official_listing');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendeur_potentiels');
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
