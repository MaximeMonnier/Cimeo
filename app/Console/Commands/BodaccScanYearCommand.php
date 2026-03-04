<?php

namespace App\Console\Commands;

use App\Models\BodaccScan;
use App\Models\BodaccScanJob;
use App\Services\BodaccScanService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Commande de scan BODACC par année (BODACC A + B).
 *
 * Usage :
 *   php artisan bodacc:scan-year 2025
 *   php artisan bodacc:scan-year 2025 --type=bodacc_a --dry-run
 *   php artisan bodacc:scan-year 2025 --resume --batch-size=50
 *
 * Note : nommée bodacc:scan-year pour ne pas entrer en conflit avec
 *        la commande bodacc:scan existante (procédures collectives).
 */
class BodaccScanYearCommand extends Command
{
    protected $signature = 'bodacc:scan-year
        {year                  : Année à scanner (ex: 2025)}
        {--type=all            : Type de scan : all | bodacc_a | bodacc_b_modif | bodacc_b_rad}
        {--resume              : Reprend depuis le dernier checkpoint (comportement par défaut)}
        {--force               : Réinitialise les jobs "done" à "pending" pour forcer un nouveau scan}
        {--dry-run             : Lit les données mais n\'écrit rien en base}
        {--debug               : Affiche l\'URL et la réponse brute de chaque requête API}
        {--batch-size=100      : Nombre d\'enregistrements par page API (max 100)}';

    protected $description = 'Scan BODACC A (cessions) et BODACC B (modifications, radiations) pour une année donnée';

    public function handle(BodaccScanService $service): int
    {
        set_time_limit(0);
        ini_set('memory_limit', '512M');

        $year      = (int) $this->argument('year');
        $type      = $this->option('type');
        $dryRun    = (bool) $this->option('dry-run');
        $force     = (bool) $this->option('force');
        $debug     = (bool) $this->option('debug');
        $batchSize = min(100, max(1, (int) $this->option('batch-size')));

        // Validation des paramètres
        if ($year < 2000 || $year > 2100) {
            $this->error("Année invalide : {$year}. Utilisez une année entre 2000 et 2100.");
            return self::FAILURE;
        }

        $validTypes = ['all', 'bodacc_a', 'bodacc_b_modif', 'bodacc_b_rad'];
        if (!in_array($type, $validTypes, true)) {
            $this->error("Type invalide : {$type}. Valeurs acceptées : " . implode(', ', $validTypes));
            return self::FAILURE;
        }

        // --force : réinitialise les jobs "done" pour permettre un nouveau scan
        if ($force) {
            $scanTypes = $type === 'all' ? array_keys(BodaccScanService::SCAN_TYPES) : [$type];
            $reset = BodaccScanJob::where('scan_year', $year)
                ->whereIn('type_annonce', $scanTypes)
                ->where('status', 'done')
                ->update(['status' => 'pending', 'last_page_processed' => 0, 'total_pages' => null, 'total_records_found' => 0]);
            if ($reset > 0) {
                $this->warn("--force : {$reset} job(s) réinitialisé(s) à 'pending'.");
            }
        }

        // Injecter la taille de page dans le service
        $service = app(BodaccScanService::class, ['rowsPerPage' => $batchSize]);

        $this->printHeader($year, $type, $dryRun, $batchSize);

        $startTime = microtime(true);

        // Afficher les checkpoints existants
        if ($this->option('resume')) {
            $this->showExistingCheckpoints($year, $type);
        }

        $lotStats     = [];
        $totalRecords = 0;
        $totalErrors  = 0;
        $startLotTime = microtime(true);

        $monthNames   = ['', 'Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Jun', 'Jul', 'Aoû', 'Sep', 'Oct', 'Nov', 'Déc'];
        $currentMonth = 0;

        $onProgress = function (
            string $scanType,
            int    $page,
            int    $totalPages,
            int    $processed,
            int    $errors,
            int    $month = 0
        ) use (
            &$lotStats,
            &$totalRecords,
            &$totalErrors,
            &$startLotTime,
            &$currentMonth,
            $monthNames,
            $dryRun,
            $debug,
            $service,
            $year
        ): void {
            $monthLabel = $month > 0 && $month <= 12 ? $monthNames[$month] : '';

            // Séparateur visuel entre les mois
            if ($month !== $currentMonth && $month > 0) {
                if ($currentMonth > 0) {
                    $this->line('  ─────────────────────────────────────────────');
                }
                $this->info("  ► {$scanType} — {$monthLabel} (mois {$month}/12)");
                $currentMonth = $month;
            }

            if ($totalPages === 0 && $page === 1) {
                $this->warn("    ⚠ {$monthLabel} : 0 résultats.");
                return;
            }

            // Affichage de la progression : une ligne toutes les 10 pages ou en mode debug
            if ($debug || $page === 1 || $page % 10 === 0 || $page === $totalPages) {
                $pct    = $totalPages > 0 ? str_pad(round($page / $totalPages * 100) . '%', 4, ' ', STR_PAD_LEFT) : '  ?%';
                $padded = str_pad("{$page}/{$totalPages}", 9);
                $this->line("    p.{$padded} {$pct} | +{$processed} records | total session: " . number_format($totalRecords + $processed));
            }

            $totalRecords += $processed;
            $totalErrors  += $errors;

            $lotStats[] = [
                'type'      => $scanType,
                'page'      => $page,
                'processed' => $processed,
                'errors'    => $errors,
                'time_ms'   => round((microtime(true) - $startLotTime) * 1000),
            ];
            $startLotTime = microtime(true);

            // Log de chaque lot
            Log::info("BodaccScan lot", [
                'type'         => $scanType,
                'page'         => "{$page}/{$totalPages}",
                'traités'      => $processed,
                'erreurs'      => $errors,
                'total_cumulé' => $totalRecords,
                'dry_run'      => $dryRun,
            ]);

            // Enrichissement SIRENE par lot : traiter les SIREN de cette page
            if (!$dryRun) {
                $this->enrichLastBatch($service, $year, $scanType);
            }
        };

        try {
            $result = $service->scanYear($year, $type, $dryRun, $onProgress);

        } catch (\Throwable $e) {
            $this->newLine();
            $this->error("Erreur critique : {$e->getMessage()}");
            Log::error('BodaccScanYear: erreur critique', ['error' => $e->getMessage()]);
            return self::FAILURE;
        }

        $this->newLine(2);

        $duration = round(microtime(true) - $startTime, 2);

        $this->printSummary($result, $totalErrors, $duration, $dryRun, $year, $type);

        return self::SUCCESS;
    }

    // =========================================================================
    // Méthodes privées d'affichage
    // =========================================================================

    private function printHeader(int $year, string $type, bool $dryRun, int $batchSize): void
    {
        $this->newLine();
        $this->line('═══════════════════════════════════════════════════════');
        $this->info("  BODACC SCAN — ANNÉE {$year}");
        $this->line('═══════════════════════════════════════════════════════');
        $this->line("  Type      : {$type}");
        $this->line("  Batch     : {$batchSize} enregistrements/page");
        $this->line("  Mode      : " . ($dryRun ? '<comment>DRY-RUN (aucune écriture)</comment>' : '<info>PRODUCTION</info>'));
        $this->line('═══════════════════════════════════════════════════════');
        $this->newLine();
    }

    private function showExistingCheckpoints(int $year, string $type): void
    {
        $scanTypes = $type === 'all' ? array_keys(BodaccScanService::SCAN_TYPES) : [$type];

        $monthNames = ['', 'Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Jun', 'Jul', 'Aoû', 'Sep', 'Oct', 'Nov', 'Déc'];

        $rows = BodaccScanJob::where('scan_year', $year)
            ->whereIn('type_annonce', $scanTypes)
            ->get(['type_annonce', 'status', 'last_page_processed', 'total_pages', 'total_records_found', 'started_at'])
            ->map(function ($j) use ($monthNames) {
                $encoded  = (int) $j->last_page_processed;
                $month    = intdiv($encoded, 1000);
                $page     = $encoded % 1000;
                $position = $encoded > 0
                    ? ($month <= 12 ? ($monthNames[$month] ?? "M{$month}") . " p.{$page}" : 'Terminé')
                    : 'Début';

                return [
                    $j->type_annonce,
                    $j->status,
                    $position,
                    number_format((int) $j->total_records_found),
                    $j->started_at?->format('d/m H:i') ?? '—',
                ];
            })
            ->toArray();

        if (!empty($rows)) {
            $this->info('Checkpoints existants :');
            $this->table(['Type', 'Statut', 'Position', 'Records trouvés', 'Démarré le'], $rows);
            $this->newLine();
        }
    }

    private function enrichLastBatch(BodaccScanService $service, int $year, string $scanType): void
    {
        // Enrichit les SIREN non encore enrichis de la dernière page traitée
        $unenriched = BodaccScan::whereNull('enriched_at')
            ->where('scan_year', $year)
            ->select('siren')
            ->distinct()
            ->limit(50)
            ->pluck('siren');

        foreach ($unenriched as $siren) {
            $service->enrichWithSirene($siren);
            usleep(500_000); // 500ms entre chaque appel INSEE
        }
    }

    private function printSummary(
        array  $result,
        int    $totalErrors,
        float  $duration,
        bool   $dryRun,
        int    $year,
        string $type
    ): void {
        $this->line('═══════════════════════════════════════════════════════');
        $this->info('  RÉSULTATS DU SCAN');
        $this->line('═══════════════════════════════════════════════════════');

        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['Année scannée',     $year],
                ['Type',              $type],
                ['Enregistrements traités', number_format($result['total_processed'])],
                ['Erreurs',           $totalErrors],
                ['Mode',              $dryRun ? 'DRY-RUN' : 'PRODUCTION'],
                ['Durée totale',      "{$duration}s"],
            ]
        );

        if (!$dryRun) {
            $this->newLine();
            $this->info('Statistiques base de données :');

            $this->table(
                ['Type annonce', 'Total en base'],
                [
                    ['cession_fonds', BodaccScan::where('scan_year', $year)->where('type_annonce', 'cession_fonds')->count()],
                    ['modification',  BodaccScan::where('scan_year', $year)->where('type_annonce', 'modification')->count()],
                    ['radiation',     BodaccScan::where('scan_year', $year)->where('type_annonce', 'radiation')->count()],
                    ['Enrichis INSEE', BodaccScan::where('scan_year', $year)->whereNotNull('enriched_at')->count()],
                ]
            );
        }

        $this->newLine();
        $this->info($dryRun
            ? 'Dry-run terminé. Relancez sans --dry-run pour écrire en base.'
            : 'Scan terminé avec succès.'
        );
    }
}
