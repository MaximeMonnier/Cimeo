<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * L'empreinte des entrées d'un score vendeur (ADR-016, « Recalcul au changement ») : le tableau des
 * propriétaires de l'ADR-010 la nomme déjà, aucune migration ne l'avait posée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendeur_scores', function (Blueprint $table): void {
            $table->char('empreinte', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('vendeur_scores', function (Blueprint $table): void {
            $table->dropColumn('empreinte');
        });
    }
};
