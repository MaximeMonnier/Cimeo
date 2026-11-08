<?php

namespace App\Console\Commands;

use App\Models\CronRun;
use App\Services\NtfyService;
use Cron\CronExpression;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Récap quotidien de l'état des crons, envoyé via ntfy.
 *
 * Liste sur les dernières 24h :
 *   ✅ les crons réussis
 *   🔴 les crons en échec, avec l'heure de Paris et le message du dernier échec
 *   ⏭️ les tâches non lancées (statut `ignored`), avec leur motif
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
    private const LONGUEUR_ERREUR = 120;

    protected $signature = 'monitor:cron-digest {--dry-run : Affiche le récap sans envoyer la notification}';

    protected $description = 'Récap quotidien (ntfy) de l\'état des crons : réussis, échoués, non lancés, non exécutés';

    public function handle(Schedule $schedule, NtfyService $ntfy): int
    {
        $since = now()->subDay();

        // 1. Agréger ce qui a tourné dans les dernières 24h, par commande
        $runs = CronRun::where('ran_at', '>=', $since)->orderBy('ran_at')->orderBy('id')->get()->groupBy('command');

        $ok = [];
        $failed = [];   // command => dernier passage en échec
        $ignored = [];  // command => dernier passage non lancé
        foreach ($runs as $command => $rows) {
            $dernierEchec = $rows->last(fn (CronRun $run): bool => $run->status === 'failed');
            $dernierIgnore = $rows->last(fn (CronRun $run): bool => $run->status === 'ignored');

            if ($dernierEchec !== null) {
                $failed[$command] = $dernierEchec;
            } elseif ($dernierIgnore !== null) {
                $ignored[$command] = $dernierIgnore;
            } else {
                $ok[] = $command;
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

            if (! $runs->has($command)) {
                $missing[$command] = true;
            }
        }

        // 3. Composer le message
        $message = $this->buildMessage($ok, $failed, $ignored, array_keys($missing));
        $problems = count($failed) + count($ignored) + count($missing);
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
     * @param  list<string>  $ok
     * @param  array<string, CronRun>  $failed
     * @param  array<string, CronRun>  $ignored
     * @param  list<string>  $missing
     */
    private function buildMessage(array $ok, array $failed, array $ignored, array $missing): string
    {
        $lines = ['Cimeo - Recap crons (24h, heure de Paris)', ''];

        $lines[] = '✅ OK ('.count($ok).')'
            .($ok ? ' : '.implode(', ', $ok) : '');

        if ($failed) {
            $items = [];
            foreach ($failed as $command => $run) {
                $items[] = $command.' ('.Carbon::parse($run->ran_at)->timezone('Europe/Paris')->format('H:i').')'
                    .(filled($run->erreur) ? ' : '.Str::limit($this->sansSecret($run->erreur), self::LONGUEUR_ERREUR, '…') : '');
            }
            $lines[] = '🔴 ECHECS ('.count($failed).') : '.implode(', ', $items);
        } else {
            $lines[] = '🔴 ECHECS (0)';
        }

        if ($ignored) {
            $items = [];
            foreach ($ignored as $command => $run) {
                $items[] = $command.(filled($run->erreur) ? ' ('.$this->sansSecret($run->erreur).')' : '');
            }
            $lines[] = '⏭️ NON LANCEES ('.count($ignored).') : '.implode(', ', $items);
        }

        if ($missing) {
            $lines[] = '⚠️ NON EXECUTES ('.count($missing).') : '.implode(', ', $missing);
        }

        return implode("\n", $lines);
    }

    /**
     * Le récapitulatif part sur un canal ntfy sans authentification. Une adresse garde son hôte et
     * son chemin, perd ses paramètres (un jeton d'appel y passe) et ses identifiants. Les signes
     * ) ] , ; ' " ` . qui la terminent, devant un blanc ou la fin du texte, restent ; un autre
     * signe accolé (: ! >) part avec les paramètres. Une erreur SQL de Laravel perd la connexion,
     * la requête et ses valeurs : elles suivent « (Connection: » jusqu'à la fin
     * (`QueryException::formatMessage()`), parenthèse fermante comprise sauf si l'écrivain a coupé
     * le message. Sa cause reste lisible, y compris la valeur qu'elle cite (« Duplicate entry
     * '…' »), qui n'est pas un secret. Appelé avant la coupure à LONGUEUR_ERREUR, qui casserait
     * ces motifs.
     */
    private function sansSecret(string $erreur): string
    {
        $sansSql = preg_replace('/ \(Connection: .*$/s', ' (requête SQL masquée)', $erreur);

        return preg_replace(
            [
                '~\b([a-z][a-z0-9+.-]*://)[^/?#\s@]+@~i',
                '~\b([a-z][a-z0-9+.-]*://[^\s?]*)\?\S*?(?=[)\],;\'"`.]*(?:\s|$))~i',
            ],
            ['$1[masqué]@', '$1?[masqué]'],
            $sansSql,
        );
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
            $tz = $event->timezone ?: config('app.timezone');
            $now = Carbon::now($tz);
            $prev = Carbon::instance((new CronExpression($event->expression))->getPreviousRunDate($now));

            return $prev->greaterThan($now->copy()->subDay());
        } catch (\Throwable) {
            return false;
        }
    }
}
