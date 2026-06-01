<?php

namespace App\Console\Commands;

use App\Models\CronRun;
use App\Services\NtfyService;
use Cron\CronExpression;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;

/**
 * Récap quotidien de l'état des crons, envoyé via ntfy.
 *
 * Liste sur les dernières 24h :
 *   ✅ les crons réussis
 *   🔴 les crons en échec
 *   ⚠️ les crons qui auraient dû tourner (d'après le planning) mais n'ont pas tourné
 *      → détecte le cas « le scheduler / un cron s'est coupé »
 *
 * Le récap est envoyé TOUS LES JOURS (même si tout est vert) : l'absence de notif
 * devient alors un signal d'alerte (serveur totalement mort).
 *
 * Cron : quotidien à 20h (après que toutes les tâches de la journée ont tourné).
 */
class CronDigestCommand extends Command
{
    protected $signature = 'monitor:cron-digest {--dry-run : Affiche le récap sans envoyer la notification}';

    protected $description = 'Récap quotidien (ntfy) de l\'état des crons : réussis, échoués, non exécutés';

    public function handle(Schedule $schedule, NtfyService $ntfy): int
    {
        $since = now()->subDay();

        // 1. Agréger ce qui a tourné dans les dernières 24h, par commande
        $runs = CronRun::where('ran_at', '>=', $since)->get()->groupBy('command');

        $ok     = [];   // command => dernière heure
        $failed = [];   // command => dernière heure
        foreach ($runs as $command => $rows) {
            $last = $rows->sortByDesc('ran_at')->first();
            if ($rows->contains(fn ($r) => $r->status === 'failed')) {
                $failed[$command] = $last->ran_at;
            } else {
                $ok[$command] = $last->ran_at;
            }
        }

        // 2. Détecter les crons attendus dans les 24h (selon le planning) mais absents
        $missing = [];
        foreach ($schedule->events() as $event) {
            $command = $this->commandName($event->command ?? '');

            if ($command === null || $command === 'monitor:cron-digest') {
                continue; // on ignore les closures et la commande de récap elle-même
            }

            if (! $this->wasDueWithin24h($event)) {
                continue; // pas censé tourner dans la fenêtre (hebdo/mensuel non échu)
            }

            if (! isset($ok[$command]) && ! isset($failed[$command])) {
                $missing[$command] = true;
            }
        }

        // 3. Composer le message
        $message = $this->buildMessage($ok, $failed, array_keys($missing));
        $problems = count($failed) + count($missing);
        $tags = $problems > 0 ? ['rotating_light'] : ['white_check_mark'];

        $this->line($message);

        if ($this->option('dry-run')) {
            $this->warn('DRY-RUN : notification non envoyée.');
            return self::SUCCESS;
        }

        $sent = $ntfy->send($message, 'Cimeo - Recap crons', $tags);
        $this->info($sent ? '✅ Récap envoyé via ntfy.' : '⚠️ Échec envoi ntfy (voir logs).');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $ok
     * @param  array<string, mixed>  $failed
     * @param  list<string>          $missing
     */
    private function buildMessage(array $ok, array $failed, array $missing): string
    {
        $lines = ['Cimeo - Recap crons (24h)', ''];

        $lines[] = '✅ OK (' . count($ok) . ')'
            . ($ok ? ' : ' . implode(', ', array_keys($ok)) : '');

        if ($failed) {
            $items = [];
            foreach ($failed as $command => $time) {
                $items[] = $command . ' (' . Carbon::parse($time)->format('H:i') . ')';
            }
            $lines[] = '🔴 ECHECS (' . count($failed) . ') : ' . implode(', ', $items);
        } else {
            $lines[] = '🔴 ECHECS (0)';
        }

        if ($missing) {
            $lines[] = '⚠️ NON EXECUTES (' . count($missing) . ') : ' . implode(', ', $missing);
        }

        return implode("\n", $lines);
    }

    private function commandName(string $raw): ?string
    {
        if ($raw === '') {
            return null;
        }

        if (preg_match('/artisan[\'"]?\s+([^\s\'"]+)/', $raw, $m)) {
            return $m[1];
        }

        return null;
    }

    /**
     * Le cron était-il censé tourner au moins une fois dans les dernières 24h ?
     * Utilise l'expression cron + le fuseau de la tâche pour gérer correctement
     * les tâches quotidiennes / hebdomadaires / mensuelles.
     */
    private function wasDueWithin24h(object $event): bool
    {
        try {
            $tz   = $event->timezone ?: config('app.timezone');
            $now  = Carbon::now($tz);
            $prev = Carbon::instance((new CronExpression($event->expression))->getPreviousRunDate($now));

            return $prev->greaterThan($now->copy()->subDay());
        } catch (\Throwable) {
            return false;
        }
    }
}
