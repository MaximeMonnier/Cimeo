<?php

namespace App\Console\Commands;

use App\Models\BodaccScan2025;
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
        {--dry-run             : Lit les données mais n\'écrit rien en base}
        {--batch-size=100      : Nombre d\'enregistrements par page API (max 100)}';

    protected $description = 'Scan BODACC A (cessions) et BODACC B (modifications, radiations) pour une année donnée';

    public function handle(BodaccScanService $service): int
    {
        set_time_limit(0);
        ini_set('memory_limit', '512M');

        $year      = (int) $this->argument('year');
        $type      = $this->option('type');
        $dryRun    = (bool) $this->option('dry-run');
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

        // Injecter la taille de page dans le service
        $service = app(BodaccScanService::class, ['rowsPerPage' => $batchSize]);

        $this->printHeader($year, $type, $dryRun, $batchSize);

        $startTime = microtime(true);

        // Afficher les checkpoints existants
        if ($this->option('resume')) {
            $this->showExistingCheckpoints($year, $type);
        }

        // Barre de progression globale
        $progressBar = $this->output->createProgressBar();
        $progressBar->setFormat(
            ' %current%/%max% pages [%bar%] %percent:3s%% | %elapsed:6s% écoulé | Type: %message%'
        );
        $progressBar->setMessage('démarrage...');

        $lotStats     = [];
        $totalRecords = 0;
        $totalErrors  = 0;
        $startLotTime = microtime(true);

        $onProgress = function (
            string $scanType,
            int    $page,
            int    $totalPages,
            int    $processed,
            int    $errors
        ) use (
            $progressBar,
            &$lotStats,
            &$totalRecords,
            &$totalErrors,
            &$startLotTime,
            $dryRun,
            $service,
            $year
        ): void {
            // Initialiser la barre sur la première page d'un type
            if ($page === 1 && $totalPages > 0) {
                $progressBar->setMaxSteps($totalPages);
                $progressBar->start();
            }

            $progressBar->setMessage("{$scanType} p.{$page}/{$totalPages}");
            $progressBar->advance();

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

        $progressBar->finish();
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

        $rows = BodaccScanJob::where('scan_year', $year)
            ->whereIn('type_annonce', $scanTypes)
            ->get(['type_annonce', 'status', 'last_page_processed', 'total_pages', 'started_at'])
            ->map(fn ($j) => [
                $j->type_annonce,
                $j->status,
                "{$j->last_page_processed} / " . ($j->total_pages ?? '?'),
                $j->started_at?->format('d/m H:i') ?? '—',
            ])
            ->toArray();

        if (!empty($rows)) {
            $this->info('Checkpoints existants :');
            $this->table(['Type', 'Statut', 'Pages', 'Démarré le'], $rows);
            $this->newLine();
        }
    }

    private function enrichLastBatch(BodaccScanService $service, int $year, string $scanType): void
    {
        // Enrichit les SIREN non encore enrichis de la dernière page traitée
        $unenriched = BodaccScan2025::whereNull('enriched_at')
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
                    ['cession_fonds', BodaccScan2025::where('type_annonce', 'cession_fonds')->count()],
                    ['modification',  BodaccScan2025::where('type_annonce', 'modification')->count()],
                    ['radiation',     BodaccScan2025::where('type_annonce', 'radiation')->count()],
                    ['Enrichis INSEE', BodaccScan2025::whereNotNull('enriched_at')->count()],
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
