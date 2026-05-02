<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\FinancialData;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ImportInpiComptesCommand extends Command
{
    protected $signature = 'inpi:import-comptes
                            {--dir= : Dossier contenant les fichiers JSON (défaut: storage/app/inpi_comptes)}
                            {--limit= : Nombre maximum de fichiers à traiter}
                            {--force : Écraser les données source=inpi existantes}
                            {--dry-run : Simulation sans écriture en base}
                            {--resume : Reprendre depuis le dernier fichier traité}';

    protected $description = 'Importe les comptes annuels INPI (stock RNE) dans financial_data';

    private const PROGRESS_FILE = 'inpi_import_progress.txt';

    // Codes liasse fiscale — bilan complet (type C)
    private const CODE_CA           = 'EE'; // Chiffre d'affaires net
    private const CODE_RESULTAT     = 'HN'; // Résultat de l'exercice
    private const CODE_TOTAL_ACTIF  = 'DL'; // Total bilan (actif)
    private const CODE_CAPITAUX     = 'DI'; // Capitaux propres

    public function handle(): int
    {
        set_time_limit(0);
        ini_set('memory_limit', '1G');

        $dir    = $this->option('dir') ?? storage_path('app/inpi_comptes');
        $limit  = $this->option('limit') ? (int) $this->option('limit') : null;
        $force  = (bool) $this->option('force');
        $dryRun = (bool) $this->option('dry-run');
        $resume = (bool) $this->option('resume');

        if (! is_dir($dir)) {
            $this->error("Dossier introuvable : {$dir}");
            $this->line("Copiez les fichiers JSON dans ce dossier, ou précisez --dir=/chemin/vers/json");
            return self::FAILURE;
        }

        // ── Chargement des SIRENs connus (HashMap pour lookup O(1)) ──────────
        $this->info('Chargement des SIRENs depuis companies...');
        $sirenMap = Company::whereNotNull('siren')
            ->where('siren', '!=', '')
            ->pluck('id', 'siren')
            ->all(); // [ 'siren' => company_id ]

        $this->info(number_format(count($sirenMap)) . ' SIRENs chargés.');

        // ── Liste des fichiers JSON ───────────────────────────────────────────
        $files = glob($dir . '/stock_*.json');
        if (empty($files)) {
            $this->error("Aucun fichier stock_*.json trouvé dans : {$dir}");
            return self::FAILURE;
        }
        sort($files);

        // ── Reprise ───────────────────────────────────────────────────────────
        $lastFile = null;
        if ($resume) {
            $progressPath = storage_path('app/' . self::PROGRESS_FILE);
            if (file_exists($progressPath)) {
                $lastFile = trim(file_get_contents($progressPath));
                $this->info("Reprise depuis : " . basename($lastFile));
                $files = array_filter($files, fn($f) => $f > $lastFile);
                $files = array_values($files);
            }
        }

        if ($limit !== null) {
            $files = array_slice($files, 0, $limit);
        }

        $totalFiles = count($files);
        $this->info("{$totalFiles} fichier(s) à traiter." . ($dryRun ? ' [DRY-RUN]' : ''));

        // ── Pré-calcul des exercices déjà en source=pappers (protection) ─────
        $this->info('Chargement des exercices Pappers existants...');
        $pappersKeys = DB::table('financial_data')
            ->where('source', 'pappers')
            ->select(['company_id', 'fiscal_year'])
            ->get()
            ->mapWithKeys(fn($r) => ["{$r->company_id}_{$r->fiscal_year}" => true])
            ->all();
        $this->info(number_format(count($pappersKeys)) . ' exercices Pappers protégés.');

        // ── Traitement ────────────────────────────────────────────────────────
        $stats = ['files' => 0, 'entries' => 0, 'matched' => 0, 'inserted' => 0, 'skipped' => 0, 'errors' => 0];

        $bar = $this->output->createProgressBar($totalFiles);
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% | %message%');
        $bar->start();

        foreach ($files as $filePath) {
            $fileName = basename($filePath);
            $bar->setMessage($fileName);

            try {
                $fileStats = $this->processFile(
                    $filePath,
                    $sirenMap,
                    $pappersKeys,
                    $force,
                    $dryRun
                );

                $stats['entries']  += $fileStats['entries'];
                $stats['matched']  += $fileStats['matched'];
                $stats['inserted'] += $fileStats['inserted'];
                $stats['skipped']  += $fileStats['skipped'];
                $stats['errors']   += $fileStats['errors'];
                $stats['files']++;

                // Sauvegarde de la progression pour --resume
                if (! $dryRun) {
                    file_put_contents(storage_path('app/' . self::PROGRESS_FILE), $filePath);
                }

            } catch (\Throwable $e) {
                $stats['errors']++;
                Log::error("inpi:import-comptes : erreur sur {$fileName}", ['error' => $e->getMessage()]);
                $this->warn(" Erreur sur {$fileName}: " . $e->getMessage());
            }

            $bar->advance();
            DB::reconnect();
        }

        $bar->setMessage('Terminé');
        $bar->finish();
        $this->newLine(2);

        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['Fichiers traités',       number_format($stats['files'])],
                ['Entrées lues',           number_format($stats['entries'])],
                ['Correspondances (SIREN)', number_format($stats['matched'])],
                ['Enregistrements importés', "<fg=green>" . number_format($stats['inserted']) . "</>"],
                ['Ignorés (Pappers/existant)', number_format($stats['skipped'])],
                ['Erreurs',                $stats['errors'] > 0 ? "<fg=red>{$stats['errors']}</>" : '0'],
            ]
        );

        if (! $dryRun && $stats['inserted'] > 0) {
            $this->info('Données importées. Lance maintenant : php artisan scoring:calculate');
        }

        return self::SUCCESS;
    }

    // =========================================================================

    private function processFile(
        string $filePath,
        array  $sirenMap,
        array  $pappersKeys,
        bool   $force,
        bool   $dryRun
    ): array {
        $stats = ['entries' => 0, 'matched' => 0, 'inserted' => 0, 'skipped' => 0, 'errors' => 0];

        $json = file_get_contents($filePath);
        // Certains fichiers INPI sont tronqués (téléchargement partiel) et se terminent
        // par une virgule orpheline sans fermeture du tableau — on répare avant de décoder.
        $trimmed = rtrim($json);
        if (str_ends_with($trimmed, ',')) {
            $json = substr($trimmed, 0, -1) . ']';
        }
        $entries = json_decode($json, true);
        unset($json, $trimmed);

        if (! is_array($entries)) {
            throw new \RuntimeException("JSON invalide dans " . basename($filePath));
        }

        $batch = [];

        foreach ($entries as $entry) {
            $stats['entries']++;

            // Ignorer les entrées supprimées
            if (! empty($entry['deleted'])) {
                continue;
            }

            $siren = $entry['siren'] ?? null;
            if (! $siren || ! isset($sirenMap[$siren])) {
                continue; // SIREN inconnu de notre base
            }

            $companyId  = $sirenMap[$siren];
            $bilan      = $entry['bilanSaisi']['bilan'] ?? null;
            $typeBilan  = $entry['typeBilan'] ?? null;

            if (! $bilan || ! in_array($typeBilan, ['C', 'S', 'K', 'B'], true)) {
                continue;
            }

            $closureDate = $bilan['identite']['dateClotureExercice'] ?? null;
            if (! $closureDate) {
                continue;
            }

            $fiscalYear = (int) substr($closureDate, 0, 4);
            if ($fiscalYear < 2010 || $fiscalYear > 2030) {
                continue;
            }

            $stats['matched']++;

            // Protection Pappers
            $key = "{$companyId}_{$fiscalYear}";
            if (isset($pappersKeys[$key]) && ! $force) {
                $stats['skipped']++;
                continue;
            }

            // Extraction des liasses
            $liasses = $this->extractLiasses($bilan);
            $revenue     = $this->liasseValue($liasses, self::CODE_CA);
            $profit      = $this->liasseValue($liasses, self::CODE_RESULTAT);
            $totalAssets = $this->liasseValue($liasses, self::CODE_TOTAL_ACTIF);
            $equity      = $this->liasseValue($liasses, self::CODE_CAPITAUX);

            // Ignorer si aucune donnée financière utile
            if ($revenue === null && $profit === null && $totalAssets === null) {
                $stats['skipped']++;
                continue;
            }

            $batch[] = [
                'company_id'     => $companyId,
                'fiscal_year'    => $fiscalYear,
                'fiscal_year_end' => $closureDate,
                'revenue'        => $revenue,
                'profit'         => $profit,
                'total_assets'   => $totalAssets,
                'equity'         => $equity,
                'source'         => 'inpi',
                'created_at'     => now(),
                'updated_at'     => now(),
            ];

            if (count($batch) >= 200) {
                $stats['inserted'] += $this->flushBatch($batch, $dryRun);
                $batch = [];
            }
        }

        if (! empty($batch)) {
            $stats['inserted'] += $this->flushBatch($batch, $dryRun);
        }

        return $stats;
    }

    private function flushBatch(array $batch, bool $dryRun): int
    {
        if ($dryRun) {
            return count($batch);
        }

        DB::table('financial_data')->upsert(
            $batch,
            ['company_id', 'fiscal_year', 'source'],
            ['revenue', 'profit', 'total_assets', 'equity', 'fiscal_year_end', 'updated_at']
        );

        return count($batch);
    }

    private function extractLiasses(array $bilan): array
    {
        $liasses = [];
        foreach ($bilan['detail']['pages'] ?? [] as $page) {
            foreach ($page['liasses'] ?? [] as $liasse) {
                $liasses[$liasse['code']] = $liasse['m1'] ?? '';
            }
        }
        return $liasses;
    }

    private function liasseValue(array $liasses, string $code): ?int
    {
        if (! isset($liasses[$code])) {
            return null;
        }
        $raw = ltrim((string) $liasses[$code], '0');
        return $raw === '' ? 0 : (int) $raw;
    }
}
