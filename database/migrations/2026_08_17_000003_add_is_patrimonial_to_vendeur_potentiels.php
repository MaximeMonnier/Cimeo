<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Drapeau « société de détention » sur les vendeurs potentiels — règle dans
 * `App\Support\SocietePatrimoniale`, valeur figée à chaque `vendeur:rebuild-potentiels`.
 *
 * ⚠️ L'index est composite `(is_patrimonial, nb_signaux, siren)` et non mono-colonne : le tri par
 *    défaut de la page Vendeurs est `nb_signaux DESC, siren DESC`, servi jusqu'ici par un parcours
 *    arrière de `(nb_signaux, siren)`. Ajouter un `WHERE is_patrimonial = 0` devant ce tri le
 *    ferait retomber en filesort — le drapeau doit donc être en TÊTE de l'index (PATTERNS.md §6).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendeur_potentiels', function (Blueprint $table) {
            $table->boolean('is_patrimonial')->default(false)->after('has_official_listing');
            $table->index(['is_patrimonial', 'nb_signaux', 'siren'], 'vp_patrimonial_signaux_idx');
        });
    }

    public function down(): void
    {
        Schema::table('vendeur_potentiels', function (Blueprint $table) {
            $table->dropIndex('vp_patrimonial_signaux_idx');
            $table->dropColumn('is_patrimonial');
        });
    }
};
