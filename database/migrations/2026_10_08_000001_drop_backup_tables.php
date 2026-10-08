<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Supprime deux tables de sauvegarde laissées par d'anciennes opérations, sans copie préalable
 * (décision #125) :
 * - `vendeur_scores_avant_force` : créée à la main, absente du code, peut manquer en prod ;
 * - `naf_format_migration_backup` : ids relevés par `2026_08_17_000001_canonicalize_naf_code_format`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('vendeur_scores_avant_force');
        Schema::dropIfExists('naf_format_migration_backup');
    }

    public function down(): void
    {
        // Rien à restaurer : les données sont irrécupérables. Un rollback qui traverse ensuite
        // `2026_08_17_000001_canonicalize_naf_code_format` échouera, faute de sa table de sauvegarde.
    }
};
