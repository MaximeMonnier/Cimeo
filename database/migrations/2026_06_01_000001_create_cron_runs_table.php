<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table de suivi des exécutions de crons (monitoring).
 *
 * Alimentée automatiquement par le listener App\Listeners\RecordCronRun à chaque
 * exécution d'une tâche planifiée. Lue par la commande monitor:cron-digest qui
 * envoie un récap quotidien via ntfy.
 *
 * Nécessaire car en prod les logs partent en stderr (pas de fichier laravel.log
 * parsable) — on a donc besoin d'une trace persistante en base.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cron_runs', function (Blueprint $table) {
            $table->id();
            $table->string('command')->index();      // ex: bodacc:enrich-inpi
            $table->string('status', 20);            // success | failed
            $table->unsignedInteger('runtime_ms')->nullable();
            $table->timestamp('ran_at')->index();    // fin d'exécution
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cron_runs');
    }
};
