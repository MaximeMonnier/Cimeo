<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SIREN du code réécrit qui n'ont pas encore d'entreprise (ADR-011) : une ligne par SIREN et par
 * domaine. Le domaine identité crée ces entreprises ; le premier domaine qui y rattache ses
 * données retire les lignes de ce SIREN, tous domaines confondus (`Rattachement::retirer`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rattachements_en_attente', function (Blueprint $table) {
            $table->id();
            $table->char('siren', 9);
            $table->string('domaine', 40);
            $table->timestamp('premiere_vue_le');
            $table->timestamp('derniere_vue_le');
            $table->timestamps();

            $table->unique(['siren', 'domaine']);
            $table->index('domaine');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rattachements_en_attente');
    }
};
