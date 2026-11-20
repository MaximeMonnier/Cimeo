<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dernier essai sans réponse de l'INSEE pour un SIREN en attente (ADR-013) : il n'est réessayé
 * qu'après 30 jours.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rattachements_en_attente', function (Blueprint $table): void {
            $table->timestamp('identite_essai_le')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('rattachements_en_attente', function (Blueprint $table): void {
            $table->dropColumn('identite_essai_le');
        });
    }
};
