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
 * ⚠️ Ne PAS confondre avec `bodacc:scan` : celle-ci alimente `bodacc_scan` (Modules Vendeur et
 * Cessions), l'autre alimente `companies` + `bodacc_announcements` (Module Reprise). Les deux
 * tables sont distinctes — faute de cron sur celle-ci, `bodacc_scan` est déjà restée figée une
 * année entière.
 */
class BodaccScanYearCommand extends Command
{
    protected $signature = 'bodacc:scan-year
        {year?                 : Année à scanner (ex: 2025). Omis si --from-year/--to-year utilisés}
        {--type=all            : Type de scan : all | bodacc_a | bodacc_b_modif | bodacc_b_rad}
        {--month=              : Ne scanner qu\'un mois précis (1-12)}
        {--refresh=            : Après la passe normale, repasse sur les N derniers mois même si l\'année est marquée "done" (défaut 2)}
        {--from-year=          : Début de plage d\'années (utilisé avec ou sans --to-year)}
        {--to-year=            : Fin de plage d\'années (défaut : même année que --from-year)}
        {--resume              : Reprend depuis le dernier checkpoint (comportement par défaut)}
        {--force               : Réinitialise les jobs "done" à "pending" pour forcer un nouveau scan}
        {--dry-run             : Lit les données mais n\'écrit rien en base}
        {--debug               : Affiche l\'URL et la réponse brute de chaque requête API}
        {--batch-size=100      : Nombre d\'enregistrements par page API (max 100)}';

    protected $description = 'Scan BODACC A (cessions) et BODACC B (modifications, radiations) pour une année donnée';

    /** Nombre de mois repassés par `--refresh` quand aucune valeur n'est fournie. */
    private const REFRESH_DEFAULT_MONTHS = 2;

    public function handle(BodaccScanService $service): int
    {
        set_time_limit(0);
        ini_set('memory_limit', '512M');

        $type      = $this->option('type');
        $dryRun    = (bool) $this->option('dry-run');
        $force     = (bool) $this->option('force');
        $debug     = (bool) $this->option('debug');
        $batchSize = min(100, max(1, (int) $this->option('batch-size')));
        $onlyMonth = $this->option('month') !== null ? (int) $this->option('month') : null;

        // --refresh : nombre de mois récents à repasser après la passe normale.
        //
        // ⚠️ `--refresh` SANS valeur et `--refresh` ABSENT renvoient tous deux `null` via
        // `option()` — Laravel mappe `{--refresh=}` sur `VALUE_OPTIONAL`, dont le défaut est null.
        // Seul `hasParameterOption()` les distingue (il gère aussi bien `--refresh` que
        // `--refresh=2`). Sans cette garde, `--refresh` seul était un no-op SILENCIEUX alors que
        // l'aide de la commande et la doc annoncent un défaut à 2 mois.
        $refresh = null;
        if ($this->input->hasParameterOption('--refresh')) {
            $raw     = $this->option('refresh');
            $refresh = ($raw === null || $raw === '') ? self::REFRESH_DEFAULT_MONTHS : (int) $raw;
            $refresh = min(12, max(1, $refresh));
        }

        // Résolution de la plage d'années
        $yearArg  = $this->argument('year');
        $fromYear = $this->option('from-year') !== null ? (int) $this->option('from-year') : null;
        $toYear   = $this->option('to-year')   !== null ? (int) $this->option('to-year')   : null;

        if ($fromYear !== null) {
            $years = range($fromYear, $toYear ?? $fromYear);
        } elseif ($yearArg !== null) {
            $years = [(int) $yearArg];
        } else {
            $this->error("Fournissez une année (ex: bodacc:scan-year 2025) ou utilisez --from-year.");
            return self::FAILURE;
        }

        // Validations
        $validTypes = ['all', 'bodacc_a', 'bodacc_b_modif', 'bodacc_b_rad'];
        if (!in_array($type, $validTypes, true)) {
            $this->error("Type invalide : {$type}. Valeurs acceptées : " . implode(', ', $validTypes));
            return self::FAILURE;
        }

        foreach ($years as $year) {
            if ($year < 2000 || $year > 2100) {
                $this->error("Année invalide : {$year}. Utilisez une année entre 2000 et 2100.");
                return self::FAILURE;
            }
        }

        if ($onlyMonth !== null && ($onlyMonth < 1 || $onlyMonth > 12)) {
            $this->error("Mois invalide : {$onlyMonth}. Doit être compris entre 1 et 12.");
            return self::FAILURE;
        }

        if ($refresh !== null && $onlyMonth !== null) {
            $this->error('--refresh et --month sont exclusifs : --month cible déjà un mois précis.');
            return self::FAILURE;
        }

        // Injecter la taille de page dans le service
        $service = app(BodaccScanService::class, ['rowsPerPage' => $batchSize]);

        $globalStart   = microtime(true);
        $globalCreated = 0;
        $globalUpdated = 0;
        $globalErrors  = 0;

        foreach ($years as $year) {
            $result = $this->runYear($service, $year, $type, $dryRun, $force, $debug, $batchSize, $onlyMonth);

            $globalCreated += $result['total_created'];
            $globalUpdated += $result['total_updated'];
            $globalErrors  += $result['total_errors'];

            // Passe de rafraîchissement — la raison d'être de l'option, voir refreshMonths().
            // `--force` est neutralisé pour ces passes par runYear lui-même (garde `$onlyMonth`).
            foreach ($refresh !== null ? $this->refreshMonths($year, $refresh) : [] as $month) {
                $result = $this->runYear($service, $year, $type, $dryRun, $force, $debug, $batchSize, $month);

                $globalCreated += $result['total_created'];
                $globalUpdated += $result['total_updated'];
                $globalErrors  += $result['total_errors'];
            }
        }

        // Résumé multi-années
        if (count($years) > 1) {
            $totalDuration = round(microtime(true) - $globalStart, 2);
            $this->newLine();
            $this->line('═══════════════════════════════════════════════════════');
            $this->info('  RÉSUMÉ GLOBAL — ' . min($years) . ' → ' . max($years));
            $this->line('═══════════════════════════════════════════════════════');
            $this->table(
                ['Métrique', 'Valeur'],
                [
                    ['Années scannées',    implode(', ', $years)],
                    ['Nouvelles annonces', number_format($globalCreated)],
                    ['Mises à jour',       number_format($globalUpdated)],
                    ['Erreurs',            $globalErrors],
                    ['Durée totale',       "{$totalDuration}s"],
                ]
            );
        }

        return self::SUCCESS;
    }

    /**
     * Les N derniers mois à repasser, bornés au mois courant.
     *
     * L'option prend un NOMBRE de mois, pas un mois : c'est ce qui lui permet de couvrir la
     * bascule de mois (le 1er août, `--refresh=2` rattrape les publications tardives de juillet).
     * Un `--month=` calculé dans la chaîne du cron ne saurait pas le faire.
     *
     * ⚠️ Vide sur une année CLOSE : `--refresh` sert à rattraper les publications récentes, or
     * une année passée n'en reçoit plus. Y renvoyer novembre-décembre (ce que donnait la borne
     * à 12) rescannait deux mois au hasard. Retour vide plutôt qu'erreur : `--from-year=2022
     * --to-year=2026 --refresh=2` reste valide et ne rafraîchit que l'année en cours.
     *
     * @return int[]
     */
    private function refreshMonths(int $year, int $count): array
    {
        if ($year !== (int) date('Y')) {
            return [];
        }

        $end = (int) date('n');

        return range(max(1, $end - $count + 1), $end);
    }

    // Logique principale par année

    private function runYear(
        BodaccScanService $service,
        int    $year,
        string $type,
        bool   $dryRun,
        bool   $force,
        bool   $debug,
        int    $batchSize,
        ?int   $onlyMonth
    ): array {
        // --force : réinitialise les jobs "done" pour permettre un nouveau scan.
        //
        // ⚠️ Sans objet — et destructeur — sur une passe MENSUELLE (`--month` / `--refresh`) :
        // la garde `done` y est déjà contournée (`$onlyMonth !== null` dans scanYear), donc le
        // reset n'ouvre rien. Il s'applique en revanche AVANT la photo du job, qui fige alors
        // l'état réinitialisé : `--force --refresh=2` laissait le job en `pending`/0, faisant
        // oublier le scan complet de l'année (~44 h) qui venait de se terminer.
        // Vérifié à l'exécution : `done`/13000 → `pending`/0 avant ce garde-fou.
        if ($force && $onlyMonth === null) {
            $scanTypes = $type === 'all' ? array_keys(BodaccScanService::SCAN_TYPES) : [$type];
            $reset = BodaccScanJob::where('scan_year', $year)
                ->whereIn('type_annonce', $scanTypes)
                ->where('status', 'done')
                ->update(['status' => 'pending', 'last_page_processed' => 0, 'total_pages' => null, 'total_records_found' => 0]);
            if ($reset > 0) {
                $this->warn("--force : {$reset} job(s) réinitialisé(s) à 'pending' pour {$year}.");
            }
        }

        $this->printHeader($year, $type, $dryRun, $batchSize, $onlyMonth);

        // Afficher les checkpoints existants
        if ($this->option('resume')) {
            $this->showExistingCheckpoints($year, $type);
        }

        $startTime    = microtime(true);
        $lotStats     = [];
        $totalRecords = 0;
        $totalErrors  = 0;
        $startLotTime = microtime(true);

        $monthNames   = ['', 'Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Jun', 'Jul', 'Aoû', 'Sep', 'Oct', 'Nov', 'Déc'];
        $currentMonth = 0;
        $monthCreated = 0;
        $monthUpdated = 0;

        $onProgress = function (
            string $scanType,
            int    $page,
            int    $totalPages,
            int    $processed,
            int    $errors,
            int    $month = 0,
            int    $pageCreated = 0,
            int    $pageUpdated = 0
        ) use (
            &$lotStats,
            &$totalRecords,
            &$totalErrors,
            &$startLotTime,
            &$currentMonth,
            &$monthCreated,
            &$monthUpdated,
            $monthNames,
            $dryRun,
            $debug,
            $service,
            $year,
            $onlyMonth
        ): void {
            $monthLabel = $month > 0 && $month <= 12 ? $monthNames[$month] : '';

            // Transition de mois : afficher résumé du mois précédent, puis header du nouveau
            if ($month !== $currentMonth && $month > 0) {
                if ($currentMonth > 0) {
                    $monthStr = str_pad($currentMonth, 2, '0', STR_PAD_LEFT);
                    $this->line(
                        "  <comment>✓ {$year}-{$monthStr}</comment> — "
                        . number_format($monthCreated) . ' nouvelles, '
                        . number_format($monthUpdated) . ' màj'
                    );
                }
                $monthStr = str_pad($month, 2, '0', STR_PAD_LEFT);
                $this->info("  ► Scanning {$year}-{$monthStr} ({$monthLabel}) — {$scanType}");
                $currentMonth = $month;
                $monthCreated = 0;
                $monthUpdated = 0;
            }

            $monthCreated += $pageCreated;
            $monthUpdated += $pageUpdated;

            if ($totalPages === 0 && $page === 1) {
                $this->warn("    ⚠ {$monthLabel} : 0 résultats.");
                return;
            }

            // Affichage progression : une ligne toutes les 10 pages ou en mode debug
            if ($debug || $page === 1 || $page % 10 === 0 || $page === $totalPages) {
                $pct    = $totalPages > 0 ? str_pad(round($page / $totalPages * 100) . '%', 4, ' ', STR_PAD_LEFT) : '  ?%';
                $padded = str_pad("{$page}/{$totalPages}", 9);
                $this->line("    p.{$padded} {$pct} | +{$pageCreated} new, +{$pageUpdated} upd | total: " . number_format($totalRecords + $processed));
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

            Log::info("BodaccScan lot", [
                'type'         => $scanType,
                'page'         => "{$page}/{$totalPages}",
                'traités'      => $processed,
                'new'          => $pageCreated,
                'updated'      => $pageUpdated,
                'erreurs'      => $errors,
                'total_cumulé' => $totalRecords,
                'dry_run'      => $dryRun,
            ]);

            // Enrichissement SIRENE par lot — passe INTÉGRALE uniquement.
            //
            // ⚠️ Une passe ciblée sur un mois (`--month` / `--refresh`) ne l'exécute pas. Elle
            // existe pour capter les NOUVELLES annonces, pas pour enrichir : l'enrichissement 2026
            // a son propre cron à 23h30, correctement cadencé (`--delay=500`, 10 000 SIREN/jour).
            // Mesuré : juillet+août = 45 801 lignes ≈ 459 pages × ~76 s (50 SIREN/page) ⇒ **~10 h
            // par nuit**, contre un verrou `withoutOverlapping(10800)` de 3 h — le cron de 21h
            // aurait débordé sur la chaîne vendeur de 00h30/00h45 qu'il alimente. Et sans rien
            // produire : avec 165 524 SIREN 2026 en attente, l'INSEE répond 429 en rafale (le
            // garde-fou d'`enrichWithSirene` laisse alors `enriched_at` à NULL, donc à retenter).
            if (!$dryRun && $onlyMonth === null) {
                $this->enrichLastBatch($service, $year, $scanType);
            }
        };

        try {
            $result = $service->scanYear($year, $type, $dryRun, $onProgress, $onlyMonth);

        } catch (\Throwable $e) {
            $this->newLine();
            $this->error("Erreur critique pour {$year} : {$e->getMessage()}");
            Log::error('BodaccScanYear: erreur critique', ['year' => $year, 'error' => $e->getMessage()]);
            return ['total_created' => 0, 'total_updated' => 0, 'total_errors' => 1, 'total_processed' => 0, 'year' => $year, 'type' => $type];
        }

        // Afficher le résumé du dernier mois
        if ($currentMonth > 0) {
            $monthStr = str_pad($currentMonth, 2, '0', STR_PAD_LEFT);
            $this->line(
                "  <comment>✓ {$year}-{$monthStr}</comment> — "
                . number_format($monthCreated) . ' nouvelles, '
                . number_format($monthUpdated) . ' màj'
            );
        }

        $this->newLine(2);

        $duration = round(microtime(true) - $startTime, 2);
        $this->printSummary($result, $totalErrors, $duration, $dryRun, $year, $type);

        return $result;
    }

    // Méthodes privées d'affichage

    private function printHeader(int $year, string $type, bool $dryRun, int $batchSize, ?int $onlyMonth): void
    {
        $this->newLine();
        $this->line('═══════════════════════════════════════════════════════');
        $monthSuffix = $onlyMonth !== null ? '-' . str_pad($onlyMonth, 2, '0', STR_PAD_LEFT) : '';
        $this->info("  BODACC SCAN — ANNÉE {$year}{$monthSuffix}");
        $this->line('═══════════════════════════════════════════════════════');
        $this->line("  Type      : {$type}");
        $this->line("  Batch     : {$batchSize} enregistrements/page");
        if ($onlyMonth !== null) {
            $this->line("  Mois      : {$onlyMonth}");
        }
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
                ['Année scannée',       $year],
                ['Type',                $type],
                ['Enregistrements traités', number_format($result['total_processed'])],
                ['Nouvelles annonces',  number_format($result['total_created'] ?? 0)],
                ['Mises à jour',        number_format($result['total_updated'] ?? 0)],
                ['Erreurs',             $totalErrors],
                ['Mode',                $dryRun ? 'DRY-RUN' : 'PRODUCTION'],
                ['Durée totale',        "{$duration}s"],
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
