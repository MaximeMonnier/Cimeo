<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Colonne `ville` sur `vendeur_potentiels` (carte d'accueil — colonne « Localisation »).
 *
 * ⚠️ `code_postal` est un `char(2)` — c'est un code DÉPARTEMENT, pas un code postal : le tableau
 * de la carte d'accueil affichait « 34 » en guise de localisation. La ville existait pourtant déjà
 * dans `companies` pour 99,4 % des vendeurs, elle n'était simplement jamais remontée.
 *
 * Alimentée par `vendeur:rebuild-potentiels` (`companies` est déjà jointe dans l'agrégation, donc
 * aucune requête supplémentaire). Le rebuild passant par `CREATE TABLE … LIKE` + swap atomique,
 * la colonne est préservée à chaque reconstruction.
 *
 * ⚠️ Pas d'index volontairement : le tri par ville pousse les valeurs manquantes en fin via une
 * expression de tête, qui rend tout index inutilisable (PATTERNS.md §6 Technique 6).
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
