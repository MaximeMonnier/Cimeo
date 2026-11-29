<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tranche d'effectif de SIRENE (groupe `effectifs`) et provenance du capital (groupe `rne`) sur
 * `companies` (ADR-015). `effectifs` reste, écrite avec la tranche : `0` y confond « non renseigné »
 * et « aucun salarié », que `tranche_effectif` distingue (`00` contre `NN`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->char('tranche_effectif', 2)->nullable();
            $table->unsignedSmallInteger('annee_effectif')->nullable();
            $table->string('effectifs_source', 20)->nullable();
            $table->timestamp('effectifs_maj_le')->nullable();
            $table->string('rne_source', 20)->nullable();
            $table->timestamp('rne_maj_le')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn([
                'tranche_effectif',
                'annee_effectif',
                'effectifs_source',
                'effectifs_maj_le',
                'rne_source',
                'rne_maj_le',
            ]);
        });
    }
};
