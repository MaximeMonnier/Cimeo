<?php

namespace App\Console\Commands;

use App\Services\InpiEnrichmentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Enrichit les enregistrements bodacc_scan avec les données INPI (RNE).
 *
 * Usage :
 *   php artisan bodacc:enrich-inpi
 *   php artisan bodacc:enrich-inpi --offset=11000 --limit=11000
 *   php artisan bodacc:enrich-inpi --force
 *   php artisan bodacc:enrich-inpi --dry-run
 *
 * Parallélisation sur 4 terminaux (quota 10k/j = ~2 500/terminal) :
 *   php artisan bodacc:enrich-inpi --offset=0     --limit=11000
 *   php artisan bodacc:enrich-inpi --offset=11000 --limit=11000
 *   php artisan bodacc:enrich-inpi --offset=22000 --limit=11000
 *   php artisan bodacc:enrich-inpi --offset=33000 --limit=12000
 */
class EnrichBodaccInpiCommand extends Command
{
    protected $signature = 'bodacc:enrich-inpi
                            {year?               : Année des enregistrements (défaut : tous)}
                            {--offset=0          : Point de départ dans la liste des SIREN non enrichis}
                            {--limit=999999      : Nombre maximum de SIREN à traiter}
                            {--force             : Re-enrichit même si inpi_enriched_at est déjà renseigné}
                            {--dry-run           : Affiche les données sans écrire en base}
                            {--session-size=200  : Nombre de SIREN par session avant une pause anti-blocage INPI}
                            {--session-pause=600 : Durée de pause entre sessions en secondes (défaut 10 min)}';

    protected $description = 'Enrichit les enregistrements BODACC avec les données INPI (capital, dirigeant, bilans PDF)';

    private const RATE_LIMIT_MS      = 300;  // 300ms entre chaque requête
    private const CHECKPOINT_EVERY  = 500;  // Log de progression tous les N SIREN
    private const CIRCUIT_BREAKER   = 15;   // Arrêt si N erreurs réseau consécutives (INPI down)

    public function handle(InpiEnrichmentService $service): int
    {
        $year         = $this->argument('year') ? (int) $this->argument('year') : null;
        $offset       = max(0, (int) $this->option('offset'));
        $limit        = max(1, (int) $this->option('limit'));
        $force        = (bool) $this->option('force');
        $dryRun       = (bool) $this->option('dry-run');
        // Plancher à 5 et non 50 : le seuil de blocage INPI est tombé à 45 SIREN (19/08/2026),
        // un plancher au-dessus rendrait toute cadence sûre inexprimable.
        $sessionSize  = max(5, (int) $this->option('session-size'));
        $sessionPause = max(0, (int) $this->option('session-pause'));

        if ($dryRun) {
            $this->info('[DRY-RUN] Aucune écriture en base.');
        }

        // --- Requête de départ ---
        // ORDER BY siren (pas id) pour rester compatible avec SELECT DISTINCT siren sur MySQL
        $baseQuery = function () use ($force, $year) {
            $q = DB::table('bodacc_scan')
                ->select('siren')
                ->whereNotNull('siren')
                ->whereRaw('LENGTH(siren) = 9')
                ->orderBy('siren');

            if (!$force) {
                $q->whereNull('inpi_enriched_at');
            }

            if ($year !== null) {
                $q->where('scan_year', $year);
            }

            return $q;
        };

        $total     = $baseQuery()->distinct()->count('siren');
        $available = max(0, $total - $offset);
        $toProcess = min($limit, $available);

        $yearLabel = $year ?? 'toutes années';
        $this->info("Année : {$yearLabel} | Disponibles : {$total} | Offset : {$offset} | Traitement : {$toProcess} | Session : {$sessionSize} SIRENs / pause {$sessionPause}s");

        if ($toProcess === 0) {
            $this->info('Rien à enrichir.');
            return self::SUCCESS;
        }

        $sirens = $baseQuery()
            ->distinct()
            ->skip($offset)
            ->take($limit)
            ->pluck('siren')
            ->values();

        // --- Barre de progression ---
        $bar = $this->output->createProgressBar($sirens->count());
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% | ✓%message%');
        $bar->setMessage('0 cap | 0 dir | 0 pdf | 0 err | 0 skip');
        $bar->start();

        // --- Compteurs ---
        $stats = [
            'processed' => 0,
            'capital'   => 0,
            'dirigeant' => 0,
            'bilans'    => 0,
            'errors'    => 0,
            'skipped'   => 0,
            'not_found' => 0,
        ];

        $consecutiveErrors = 0;

        foreach ($sirens as $siren) {
            $result = $service->enrichSiren($siren, $force, $dryRun);

            $stats['processed']++;

            if ($result['skipped']) {
                $stats['skipped']++;
                $consecutiveErrors = 0;
            } elseif ($result['not_found']) {
                $stats['not_found']++;
                $consecutiveErrors = 0;
            } else {
                if ($result['capital'])    $stats['capital']++;
                if ($result['dirigeant'])  $stats['dirigeant']++;
                if ($result['bilans_pdf']) $stats['bilans']++;
                if ($result['error']) {
                    $stats['errors']++;
                    $consecutiveErrors++;
                } else {
                    $consecutiveErrors = 0;
                }
            }

            $bar->setMessage(
                "{$stats['capital']} cap | {$stats['dirigeant']} dir | {$stats['bilans']} pdf"
                . " | {$stats['errors']} err | {$stats['skipped']} skip"
            );
            $bar->advance();

            // Pause anti-blocage INPI : toutes les N requêtes, marquer une pause
            // L'INPI bloque les IPs datacenter. Seuil re-mesuré le 19/08/2026 : coupure nette
            // après 45 SIREN (~90 requêtes, 2 appels par SIREN), pas 230 comme écrit jusqu'ici.
            // Une session plus large que le seuil n'atteint jamais cette pause.
            if ($sessionPause > 0
                && $stats['processed'] % $sessionSize === 0
                && $stats['processed'] < $toProcess
            ) {
                $bar->clear();
                $this->info("⏸ Pause {$sessionPause}s (session {$sessionSize} SIRENs atteinte — anti-blocage INPI)...");
                sleep($sessionPause);
                $bar->display();
            }

            // Circuit-breaker : INPI semble hors ligne, inutile de continuer
            if ($consecutiveErrors >= self::CIRCUIT_BREAKER) {
                $bar->finish();
                $this->newLine(2);
                $this->warn("⚡ Circuit-breaker déclenché après {$consecutiveErrors} erreurs consécutives.");
                $this->warn("   IP probablement bloquée par l'INPI — cause la plus fréquente. Vérifier le");
                $this->warn("   détail dans storage/logs/laravel.log avant de conclure à une panne de l'API.");
                Log::warning('INPI enrich interrompu — circuit-breaker', array_merge($stats, ['year' => $yearLabel]));
                return self::FAILURE;
            }

            // Checkpoint toutes les N requêtes
            if ($stats['processed'] % self::CHECKPOINT_EVERY === 0) {
                Log::info('INPI enrich checkpoint', array_merge($stats, [
                    'siren_courant' => $siren,
                    'year'          => $yearLabel,
                ]));
            }

            // Rate limit
            usleep(self::RATE_LIMIT_MS * 1000);
        }

        $bar->setMessage(
            "{$stats['capital']} cap | {$stats['dirigeant']} dir | {$stats['bilans']} pdf"
            . " | {$stats['errors']} err | {$stats['skipped']} skip"
        );
        $bar->finish();
        $this->newLine(2);

        // --- Récapitulatif final ---
        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['SIREN traités',            $stats['processed']],
                ['Capital trouvé',           "<fg=green>{$stats['capital']}</>"],
                ['Dirigeant trouvé',         "<fg=green>{$stats['dirigeant']}</>"],
                ['Bilans PDF trouvés',        "<fg=green>{$stats['bilans']}</>"],
                ['Non trouvés (RNE)',         $stats['not_found']],
                ['Déjà enrichis (skippés)',   $stats['skipped']],
                ['Erreurs',                  $stats['errors'] > 0 ? "<fg=red>{$stats['errors']}</>" : 0],
            ]
        );

        Log::info('INPI enrich terminé', array_merge($stats, ['year' => $yearLabel]));

        $this->info('Enrichissement INPI terminé.');
        return self::SUCCESS;
    }
}
