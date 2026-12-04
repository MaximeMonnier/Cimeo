<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Offres de reprise relevées sur Actify, une ligne par fiche (#585). Ni contact de l'étude ni rue :
 * données personnelles, non gardées.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offres_reprise', function (Blueprint $table): void {
            $table->id();
            // Adresse de la fiche, sa clé : la référence d'Actify manque sur certaines fiches.
            $table->string('adresse', 400)->unique();
            $table->string('reference', 60)->nullable();
            $table->string('titre');
            $table->string('statut', 60)->nullable();
            $table->date('publiee_le')->nullable();
            $table->date('offres_avant_le')->nullable();
            $table->string('chiffre_affaires', 60)->nullable();
            $table->string('effectif', 60)->nullable();
            $table->string('code_postal', 5)->nullable();
            $table->string('commune', 100)->nullable();
            $table->char('siren', 9)->nullable()->index();
            $table->string('rattachement', 30)->nullable();
            // Dernière modification annoncée par le plan de site : une fiche plus récente est relue.
            $table->dateTime('modifiee_le');
            $table->dateTime('lue_le');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offres_reprise');
    }
};
