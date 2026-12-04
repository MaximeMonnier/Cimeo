<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Le rattachement des offres de reprise (#585) cherche les entreprises d'un code postal : sans cet
 * index, l'index `(departement, famille)` parcourt tout le département, 2,3 s pour Paris 8e en dev
 * (178 695 lignes). Posé aussi sur la jumelle, même nom : l'échange du chargement mensuel passe les
 * index d'une table à l'autre (ADR-013).
 */
return new class extends Migration
{
    private const INDEX = 'sirene_ent_dept_cp_idx';

    private const TABLES = ['sirene_entreprises', 'sirene_entreprises_chargement'];

    public function up(): void
    {
        foreach (self::TABLES as $nom) {
            Schema::table($nom, fn (Blueprint $table) => $table->index(['departement', 'code_postal'], self::INDEX));
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $nom) {
            Schema::table($nom, fn (Blueprint $table) => $table->dropIndex(self::INDEX));
        }
    }
};
