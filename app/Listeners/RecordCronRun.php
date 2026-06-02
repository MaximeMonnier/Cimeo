<?php

namespace App\Listeners;

use App\Models\CronRun;
use Illuminate\Console\Events\ScheduledBackgroundTaskFinished;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Support\Facades\Log;

/**
 * Enregistre chaque exécution de tâche planifiée dans la table `cron_runs`.
 *
 * Branché sur les événements du scheduler dans AppServiceProvider — un seul point,
 * sans avoir à modifier les ~20 définitions de crons de bootstrap/app.php.
 *
 * Gestion des tâches runInBackground :
 *   - ScheduledTaskFinished se déclenche au *démarrage* d'une tâche background
 *     (juste après le fork) → on l'ignore pour ces tâches.
 *   - ScheduledBackgroundTaskFinished se déclenche à la *fin réelle* (via
 *     schedule:finish) → c'est là qu'on enregistre les tâches background.
 *   - ScheduledTaskFailed couvre les exceptions des tâches foreground.
 *
 * Le statut succès/échec est déduit du code de sortie (exitCode === 0 = succès).
 */
class RecordCronRun
{
    public function handle(object $event): void
    {
        try {
            $task = $event->task ?? null;
            if ($task === null) {
                return;
            }

            // Tâche background : on attend ScheduledBackgroundTaskFinished (fin réelle).
            if ($event instanceof ScheduledTaskFinished && ($task->runInBackground ?? false)) {
                return;
            }

            $command = $this->commandName($task->command ?? null);
            if ($command === null) {
                return; // tâche closure / sans commande artisan
            }

            if ($event instanceof ScheduledTaskFailed) {
                $status    = 'failed';
                $runtimeMs = null;
            } else {
                $status    = (($task->exitCode ?? 0) === 0) ? 'success' : 'failed';
                $runtimeMs = isset($event->runtime) ? (int) round(((float) $event->runtime) * 1000) : null;
            }

            CronRun::create([
                'command'    => $command,
                'status'     => $status,
                'runtime_ms' => $runtimeMs,
                'ran_at'     => now(),
            ]);
        } catch (\Throwable $e) {
            // Le monitoring ne doit JAMAIS faire échouer un cron.
            Log::warning('RecordCronRun: échec enregistrement', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Extrait le nom de commande artisan depuis la commande shell complète.
     * Ex : "'/usr/bin/php' 'artisan' bodacc:enrich-sirene --year=2025" → "bodacc:enrich-sirene"
     */
    private function commandName(?string $raw): ?string
    {
        if (empty($raw)) {
            return null;
        }

        if (preg_match('/artisan[\'"]?\s+([^\s\'"]+)/', $raw, $m)) {
            return $m[1];
        }

        return null;
    }
}
