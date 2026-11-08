<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Point de reprise des tâches du code réécrit (ADR-011, règle 4 de l'ADR-010) : une ligne par
 * commande, avec sa dernière clé traitée ou son dernier jour couvert.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('taches_avancement', function (Blueprint $table) {
            $table->id();
            $table->string('tache', 100)->unique();
            $table->string('position', 100)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('taches_avancement');
    }
};
