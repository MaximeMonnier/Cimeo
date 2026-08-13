<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Colonne `ville` sur `vendeur_potentiels` (carte d'accueil — colonne « Localisation »).
 *
 * `code_postal` est stockée en `char(2)` (c'est un code département, pas un code postal) : le
 * tableau de la carte d'accueil affichait donc « 34 » en guise de localisation pour les 152k
 * vendeurs. La ville existe pourtant déjà dans `companies` pour 99,4 % d'entre eux (151 665 /
 * 152 555) — elle était simplement jamais remontée.
 *
 * Alimentée par `vendeur:rebuild-potentiels` (`MAX(NULLIF(c.city, ''))` — `companies` est déjà
 * jointe dans l'agrégation, aucune requête supplémentaire).
 *
 * ⚠️ Pas d'index : le tri par ville pousse les valeurs manquantes en fin via une expression de
 * tête (`ville IS NULL OR ville = ''`), qui rend tout index inutilisable (EXPLAIN : key=NULL,
 * Using filesort — vérifié sur `raison_sociale`). Coût mesuré ~300 ms sur action explicite.
 *
 * `vendeur:rebuild-potentiels` reconstruit la table via `CREATE TABLE … LIKE` (qui copie la
 * structure) puis swap atomique : cette colonne est donc préservée à chaque rebuild.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vendeur_potentiels') || Schema::hasColumn('vendeur_potentiels', 'ville')) {
            return;
        }

        Schema::table('vendeur_potentiels', function ($table) {
            $table->string('ville')->nullable()->after('code_postal');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('vendeur_potentiels') && Schema::hasColumn('vendeur_potentiels', 'ville')) {
            Schema::table('vendeur_potentiels', fn ($table) => $table->dropColumn('ville'));
        }
    }
};
