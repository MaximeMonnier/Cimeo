<?php

namespace App\Console\Commands;

use App\Services\BodaccScanService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Commande de backfill BODACC sur une plage d'années.
 *
 * Usage :
 *   php artisan bodacc:backfill --from=2022 --to=2024
 *   php artisan bodacc:backfill --from=2020 --to=2023 --skip-existing
 *   php artisan bodacc:backfill --from=2022 --to=2022 --type=bodacc_a --dry-run
 *
 * Lance le scan année/mois par année/mois avec 2s de pause entre chaque mois,
 * puis affiche un résumé final : total nouvelles annonces, total mises à jour, durée totale.
 */
class BodaccBackfillCommand extends Command
{
    protected $signature = 'bodacc:backfill
        {--from=2022         : Année de début du backfill (incluse)}
        {--to=               : Année de fin du backfill (incluse, défaut : même que --from)}
        {--type=all          : Type de scan : all | bodacc_a | bodacc_b_modif | bodacc_b_rad}
        {--skip-existing     : Ignorer les années déjà entièrement scannées (status=done)}
        {--dry-run           : Lit les données mais n\'écrit rien en base}
        {--batch-size=100    : Nombre d\'enregistrements par page API (max 100)}
        {--pause=2           : Pause en secondes entre chaque mois (défaut: 2)}';

    protected $description = 'Backfill BODACC A+B sur une plage d\'années (mois par mois avec pause)';

    private array $monthNames = ['', 'Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Jun', 'Jul', 'Aoû', 'Sep', 'Oct', 'Nov', 'Déc'];

    public function handle(BodaccScanService $service): int
    {
        set_time_limit(0);
        ini_set('memory_limit', '512M');

        $fromYear    = (int) $this->option('from');
        $toYear      = $this->option('to') !== null ? (int) $this->option('to') : $fromYear;
        $type        = $this->option('type');
        $skipExist   = (bool) $this->option('skip-existing');
        $dryRun      = (bool) $this->option('dry-run');
        $batchSize   = min(100, max(1, (int) $this->option('batch-size')));
        $pauseSec    = max(0, (int) $this->option('pause'));

        // Validations
        if ($fromYear < 2000 || $fromYear > 2100 || $toYear < $fromYear || $toYear > 2100) {
            $this->error("Plage d'années invalide : {$fromYear} → {$toYear}.");
            return self::FAILURE;
        }

        $validTypes = ['all', 'bodacc_a', 'bodacc_b_modif', 'bodacc_b_rad'];
        if (!in_array($type, $validTypes, true)) {
            $this->error("Type invalide : {$type}. Valeurs acceptées : " . implode(', ', $validTypes));
            return self::FAILURE;
        }

        $years = range($fromYear, $toYear);

        $service = app(BodaccScanService::class, ['rowsPerPage' => $batchSize]);

        $this->printHeader($fromYear, $toYear, $type, $dryRun, $batchSize, $pauseSec, $skipExist);

        $globalStart   = microtime(true);
        $globalCreated = 0;
        $globalUpdated = 0;
        $globalErrors  = 0;
        $skippedYears  = [];
        $scannedYears  = [];

        foreach ($years as $year) {
            // --skip-existing : sauter les années déjà complètes
            if ($skipExist && $service->isYearComplete($year)) {
                $this->line("  <comment>↷ {$year} déjà complet — ignoré (--skip-existing)</comment>");
                $skippedYears[] = $year;
                continue;
            }

            $this->newLine();
            $this->line("┌─────────────────────────────────────────────────────");
            $this->info("│  ANNÉE {$year}");
            $this->line("└─────────────────────────────────────────────────────");

            $scanTypes = $type === 'all' ? array_keys(BodaccScanService::SCAN_TYPES) : [$type];

            $yearCreated = 0;
            $yearUpdated = 0;
            $yearErrors  = 0;
            $yearStart   = microtime(true);

            foreach ($scanTypes as $scanType) {
                $this->newLine();
                $this->line("  <info>▶ {$scanType}</info>");

                for ($month = 1; $month <= 12; $month++) {
                    $monthStr   = str_pad($month, 2, '0', STR_PAD_LEFT);
                    $monthLabel = $this->monthNames[$month];

                    $this->line("  ► Scanning {$year}-{$monthStr} ({$monthLabel})...");

                    $monthCreated = 0;
                    $monthUpdated = 0;
                    $monthErrors  = 0;

                    $onProgress = function (
                        string $pScanType,
                        int    $page,
                        int    $totalPages,
                        int    $processed,
                        int    $errors,
                        int    $pMonth = 0,
                        int    $pageCreated = 0,
                        int    $pageUpdated = 0
                    ) use (&$monthCreated, &$monthUpdated, &$monthErrors, &$yearCreated, &$yearUpdated, &$yearErrors, &$globalCreated, &$globalUpdated, &$globalErrors): void {
                        $monthCreated  += $pageCreated;
                        $monthUpdated  += $pageUpdated;
                        $monthErrors   += $errors;
                        $yearCreated   += $pageCreated;
                        $yearUpdated   += $pageUpdated;
                        $yearErrors    += $errors;
                        $globalCreated += $pageCreated;
                        $globalUpdated += $pageUpdated;
                        $globalErrors  += $errors;
                    };

                    try {
                        $service->scanYear($year, $scanType, $dryRun, $onProgress, $month);

                        $this->line(
                            "    <comment>✓ {$year}-{$monthStr}</comment> — "
                            . number_format($monthCreated) . ' nouvelles, '
                            . number_format($monthUpdated) . ' màj'
                            . ($monthErrors > 0 ? ", <fg=red>{$monthErrors} erreurs</>" : '')
                        );

                        Log::info("BodaccBackfill: mois terminé", [
                            'year'    => $year,
                            'month'   => $month,
                            'type'    => $scanType,
                            'created' => $monthCreated,
                            'updated' => $monthUpdated,
                            'errors'  => $monthErrors,
                        ]);

                    } catch (\Throwable $e) {
                        $this->error("    ✗ {$year}-{$monthStr} échoué : {$e->getMessage()}");
                        $globalErrors++;
                        Log::error("BodaccBackfill: mois échoué", [
                            'year'  => $year,
                            'month' => $month,
                            'type'  => $scanType,
                            'error' => $e->getMessage(),
                        ]);
                    }

                    // Pause entre les mois
                    if ($pauseSec > 0 && $month < 12) {
                        sleep($pauseSec);
                    }
                }
            }

            $yearDuration = round(microtime(true) - $yearStart, 1);
            $this->newLine();
            $this->line(
                "  <info>Année {$year} terminée</info> en {$yearDuration}s — "
                . number_format($yearCreated) . ' nouvelles, '
                . number_format($yearUpdated) . ' màj'
            );

            $scannedYears[] = $year;

            // Pause de 2s entre les années (sauf la dernière)
            if ($year !== end($years) && $pauseSec > 0) {
                sleep($pauseSec);
            }
        }

        $totalDuration = round(microtime(true) - $globalStart, 2);

        $this->printSummary(
            $scannedYears,
            $skippedYears,
            $globalCreated,
            $globalUpdated,
            $globalErrors,
            $totalDuration,
            $dryRun
        );

        return self::SUCCESS;
    }

    // =========================================================================
    // Affichage
    // =========================================================================

    private function printHeader(
        int    $fromYear,
        int    $toYear,
        string $type,
        bool   $dryRun,
        int    $batchSize,
        int    $pauseSec,
        bool   $skipExist
    ): void {
        $this->newLine();
        $this->line('═══════════════════════════════════════════════════════');
        $this->info("  BODACC BACKFILL — {$fromYear} → {$toYear}");
        $this->line('═══════════════════════════════════════════════════════');
        $this->line("  Type          : {$type}");
        $this->line("  Plage         : {$fromYear} → {$toYear} (" . ($toYear - $fromYear + 1) . " année(s))");
        $this->line("  Batch         : {$batchSize} enregistrements/page");
        $this->line("  Pause         : {$pauseSec}s entre chaque mois");
        $this->line("  Skip existing : " . ($skipExist ? 'oui' : 'non'));
        $this->line("  Mode          : " . ($dryRun ? '<comment>DRY-RUN (aucune écriture)</comment>' : '<info>PRODUCTION</info>'));
        $this->line('═══════════════════════════════════════════════════════');
    }

    private function printSummary(
        array $scannedYears,
        array $skippedYears,
        int   $totalCreated,
        int   $totalUpdated,
        int   $totalErrors,
        float $totalDuration,
        bool  $dryRun
    ): void {
        $this->newLine(2);
        $this->line('═══════════════════════════════════════════════════════');
        $this->info('  RÉSUMÉ FINAL DU BACKFILL');
        $this->line('═══════════════════════════════════════════════════════');

        $rows = [
            ['Années scannées',  empty($scannedYears) ? '—' : implode(', ', $scannedYears)],
            ['Années ignorées',  empty($skippedYears) ? '—' : implode(', ', $skippedYears)],
            ['Nouvelles annonces', number_format($totalCreated)],
            ['Mises à jour',     number_format($totalUpdated)],
            ['Total traités',    number_format($totalCreated + $totalUpdated)],
            ['Erreurs',          $totalErrors],
            ['Mode',             $dryRun ? 'DRY-RUN' : 'PRODUCTION'],
            ['Durée totale',     "{$totalDuration}s"],
        ];

        $this->table(['Métrique', 'Valeur'], $rows);

        $this->newLine();
        if ($totalErrors > 0) {
            $this->warn("Backfill terminé avec {$totalErrors} erreur(s). Consultez les logs pour le détail.");
        } else {
            $this->info($dryRun
                ? 'Dry-run terminé. Relancez sans --dry-run pour écrire en base.'
                : 'Backfill terminé avec succès.'
            );
        }
    }
}
