<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ImportDatainfogreffeChiffresClesCommand extends Command
{
    protected $signature = 'datainfogreffe:import-chiffres-cles
                            {--dir= : Dossier contenant les CSV (défaut: storage/app/datainfogreffe)}
                            {--limit= : Nombre maximum de lignes à traiter par fichier}
                            {--force : Écraser les entrées datainfogreffe existantes}
                            {--dry-run : Simulation sans écriture en base}
                            {--update-companies : Met aussi à jour effectifs et naf_code dans companies}';

    protected $description = 'Importe les Chiffres Clés DataInfogreffe (CSV) dans financial_data';

    public function handle(): int
    {
        set_time_limit(0);
        ini_set('memory_limit', '1G');

        $dir            = $this->option('dir') ?? storage_path('app/datainfogreffe');
        $limit          = $this->option('limit') ? (int) $this->option('limit') : null;
        $force          = (bool) $this->option('force');
        $dryRun         = (bool) $this->option('dry-run');
        $updateCompanies = (bool) $this->option('update-companies');

        if (! is_dir($dir)) {
            $this->error("Dossier introuvable : {$dir}");
            $this->line("Créez le dossier et placez vos CSV dedans : mkdir -p {$dir}");
            return self::FAILURE;
        }

        $files = glob($dir . '/*.csv');
        if (empty($files)) {
            $this->error("Aucun fichier .csv trouvé dans : {$dir}");
            return self::FAILURE;
        }
        sort($files);

        // ── HashMap SIREN → company_id ────────────────────────────────────────
        $this->info('Chargement des SIRENs depuis companies...');
        $sirenMap = DB::table('companies')
            ->whereNull('deleted_at')
            ->whereNotNull('siren')
            ->pluck('id', 'siren')
            ->all();
        $this->info(number_format(count($sirenMap)) . ' SIRENs chargés.');

        // ── Protection Pappers ────────────────────────────────────────────────
        $pappersKeys = DB::table('financial_data')
            ->where('source', 'pappers')
            ->select(['company_id', 'fiscal_year'])
            ->get()
            ->mapWithKeys(fn ($r) => ["{$r->company_id}_{$r->fiscal_year}" => true])
            ->all();
        $this->info(number_format(count($pappersKeys)) . ' exercices Pappers protégés.');

        // ── Traitement des fichiers ───────────────────────────────────────────
        $totalStats = ['files' => 0, 'rows' => 0, 'matched' => 0, 'inserted' => 0, 'skipped' => 0, 'errors' => 0];

        foreach ($files as $filePath) {
            $this->newLine();
            $this->line('→ ' . basename($filePath));

            try {
                $fileStats = $this->processFile(
                    $filePath, $sirenMap, $pappersKeys, $force, $dryRun, $updateCompanies, $limit
                );

                foreach ($fileStats as $k => $v) {
                    $totalStats[$k] += $v;
                }
                $totalStats['files']++;

            } catch (\Throwable $e) {
                $this->error('  Erreur : ' . $e->getMessage());
                Log::error('datainfogreffe:import-chiffres-cles', [
                    'file'  => basename($filePath),
                    'error' => $e->getMessage(),
                ]);
            }

            DB::reconnect();
        }

        // ── Résumé ────────────────────────────────────────────────────────────
        $this->newLine();
        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['Fichiers traités',              $totalStats['files']],
                ['Lignes lues',                   number_format($totalStats['rows'])],
                ['Correspondances SIREN',          number_format($totalStats['matched'])],
                ['Exercices importés',             '<fg=green>' . number_format($totalStats['inserted']) . '</>'],
                ['Ignorés (Pappers/existant)',     number_format($totalStats['skipped'])],
                ['Erreurs',                        $totalStats['errors'] > 0 ? "<fg=red>{$totalStats['errors']}</>" : '0'],
            ]
        );

        if (! $dryRun && $totalStats['inserted'] > 0) {
            $this->info('Import terminé. Lance maintenant : php artisan scoring:calculate');
        }

        return self::SUCCESS;
    }

    // =========================================================================

    private function processFile(
        string $filePath,
        array  $sirenMap,
        array  $pappersKeys,
        bool   $force,
        bool   $dryRun,
        bool   $updateCompanies,
        ?int   $limit
    ): array {
        $stats = ['rows' => 0, 'matched' => 0, 'inserted' => 0, 'skipped' => 0, 'errors' => 0];

        $handle = fopen($filePath, 'r');
        if (! $handle) {
            throw new \RuntimeException("Impossible d'ouvrir le fichier.");
        }

        // Ignore le BOM UTF-8 si présent
        $bom = fread($handle, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($handle);
        }

        $rawHeader = fgetcsv($handle, 0, ';');
        if (! $rawHeader) {
            fclose($handle);
            throw new \RuntimeException('En-tête manquant.');
        }
        $header = array_map('trim', $rawHeader);

        $bar = $this->output->createProgressBar();
        $bar->setFormat(' %current% lignes traitées [%bar%] %message%');
        $bar->start();

        $financialBatch  = [];
        $companyUpdates  = [];
        $now             = now()->toDateTimeString();

        while (($row = fgetcsv($handle, 0, ';')) !== false) {
            if ($limit !== null && $stats['rows'] >= $limit) {
                break;
            }

            $stats['rows']++;

            // Aligne le nombre de colonnes sur l'en-tête
            $row  = array_pad($row, count($header), null);
            $data = array_combine($header, $row);

            $siren = trim($data['Siren'] ?? '');
            if (! preg_match('/^\d{9}$/', $siren) || ! isset($sirenMap[$siren])) {
                continue;
            }

            $companyId = $sirenMap[$siren];
            $stats['matched']++;

            // ── 3 millesimes par ligne ────────────────────────────────────────
            foreach ([1, 2, 3] as $n) {
                $millesime = trim($data["Millesime {$n}"] ?? '');
                if (! $millesime || ! ctype_digit($millesime)) {
                    continue;
                }

                $fiscalYear = (int) $millesime;
                if ($fiscalYear < 2010 || $fiscalYear > 2030) {
                    continue;
                }

                $revenue   = $this->parseAmount($data["CA {$n}"] ?? '');
                $profit    = $this->parseAmount($data["Résultat {$n}"] ?? '');
                $employees = $this->parseAmount($data["Effectif {$n}"] ?? '');

                if ($revenue === null && $profit === null && $employees === null) {
                    continue; // Tout confidentiel — rien à stocker
                }

                $key = "{$companyId}_{$fiscalYear}";
                if (isset($pappersKeys[$key]) && ! $force) {
                    $stats['skipped']++;
                    continue;
                }

                $closureDate = trim($data["Date de cloture exercice {$n}"] ?? '') ?: null;

                $financialBatch[] = [
                    'company_id'      => $companyId,
                    'fiscal_year'     => $fiscalYear,
                    'fiscal_year_end' => $closureDate,
                    'revenue'         => $revenue,
                    'profit'          => $profit,
                    'employees'       => $employees,
                    'source'          => 'datainfogreffe',
                    'created_at'      => $now,
                    'updated_at'      => $now,
                ];
            }

            // ── Mise à jour companies (optionnelle) ───────────────────────────
            if ($updateCompanies) {
                $nafCode   = $this->normalizeNafCode($data['Code APE'] ?? '');
                $effectifs = $this->parseAmount($data['Effectif 1'] ?? '');

                if ($nafCode !== null || $effectifs !== null) {
                    $companyUpdates[$companyId] = array_filter([
                        'naf_code'  => $nafCode,
                        'effectifs' => $effectifs,
                    ], fn ($v) => $v !== null);
                }
            }

            if (count($financialBatch) >= 500) {
                $stats['inserted'] += $this->flushFinancialBatch($financialBatch, $dryRun);
                $financialBatch = [];
            }

            if (count($companyUpdates) >= 1000) {
                $this->flushCompanyUpdates($companyUpdates, $dryRun);
                $companyUpdates = [];
            }

            $bar->setMessage($siren);
            $bar->advance();
        }

        if (! empty($financialBatch)) {
            $stats['inserted'] += $this->flushFinancialBatch($financialBatch, $dryRun);
        }
        if (! empty($companyUpdates)) {
            $this->flushCompanyUpdates($companyUpdates, $dryRun);
        }

        fclose($handle);
        $bar->finish();
        $this->newLine();

        return $stats;
    }

    private function flushFinancialBatch(array $batch, bool $dryRun): int
    {
        if ($dryRun) {
            return count($batch);
        }

        DB::table('financial_data')->upsert(
            $batch,
            ['company_id', 'fiscal_year', 'source'],
            ['revenue', 'profit', 'employees', 'fiscal_year_end', 'updated_at']
        );

        return count($batch);
    }

    private function flushCompanyUpdates(array $updates, bool $dryRun): void
    {
        if ($dryRun || empty($updates)) {
            return;
        }

        foreach ($updates as $companyId => $fields) {
            DB::table('companies')
                ->where('id', $companyId)
                ->whereNull('deleted_at')
                ->update($fields);
        }
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Convertit "Confidentiel" ou vide en null, sinon retourne l'entier.
     */
    private function parseAmount(string $value): ?int
    {
        $value = trim($value);

        if ($value === '' || stripos($value, 'confidentiel') !== false) {
            return null;
        }

        $cleaned = preg_replace('/[^\d\-]/', '', $value);

        return ($cleaned !== '' && $cleaned !== '-') ? (int) $cleaned : null;
    }

    /**
     * Normalise le code APE DataInfogreffe vers le format SIRENE avec point.
     * "6420Z" → "64.20Z"
     */
    private function normalizeNafCode(string $code): ?string
    {
        $code = trim($code);

        if ($code === '') {
            return null;
        }

        // Déjà au bon format
        if (str_contains($code, '.')) {
            return $code;
        }

        // Format 5 chars sans point : "6420Z" → "64.20Z"
        if (strlen($code) === 5) {
            return substr($code, 0, 2) . '.' . substr($code, 2);
        }

        return $code;
    }
}
