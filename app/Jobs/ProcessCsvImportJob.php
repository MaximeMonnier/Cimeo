<?php

namespace App\Jobs;

use App\Http\Controllers\ModuleCessions\CsvImportController;
use App\Models\CsvImport;
use App\Models\RcsChange2025;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Traitement en arrière-plan d'un fichier CSV DataInfogreffe.
 *
 * Algorithme en deux passes :
 *   1. Comptage des lignes "signal" → total_rows
 *   2. Import ligne par ligne avec upsert sur (siren, date_changement, type_changement)
 *
 * Supporte les fichiers de 100 000+ lignes sans timeout grâce au streaming fgetcsv.
 */
class ProcessCsvImportJob implements ShouldQueue
{
    use Queueable;

    /** Pas de timeout : les gros fichiers peuvent prendre plusieurs minutes. */
    public int $timeout = 0;

    /** Nombre de retries en cas d'échec inattendu. */
    public int $tries = 1;

    public function __construct(
        public readonly int    $importId,
        public readonly string $filePath,
        public readonly ?array $columnMapping = null
    ) {}

    public function handle(): void
    {
        $import = CsvImport::findOrFail($this->importId);
        $import->update(['status' => 'processing']);

        $fullPath = Storage::disk('local')->path($this->filePath);

        if (!file_exists($fullPath)) {
            $import->update(['status' => 'failed']);
            Log::error("ProcessCsvImportJob: fichier introuvable", ['path' => $fullPath]);
            return;
        }

        try {
            [$sep, $header, $mapping] = $this->openAndReadHeader($fullPath);

            // ── Passe 1 : compter les lignes signal ───────────────────────
            $totalSignalRows = $this->countSignalRows($fullPath, $sep, $header, $mapping);
            $import->update(['total_rows' => $totalSignalRows]);

            // ── Passe 2 : import ──────────────────────────────────────────
            $this->processRows($fullPath, $sep, $header, $mapping, $import);

        } catch (\Throwable $e) {
            $import->update(['status' => 'failed']);
            Log::error("ProcessCsvImportJob: erreur critique", [
                'import_id' => $this->importId,
                'error'     => $e->getMessage(),
            ]);
            return;
        } finally {
            // Nettoyage du fichier temporaire
            Storage::disk('local')->delete($this->filePath);
        }

        Log::info("ProcessCsvImportJob: import #{$this->importId} terminé", [
            'processed' => $import->fresh()->processed_rows,
            'skipped'   => $import->fresh()->skipped_rows,
            'errors'    => $import->fresh()->error_rows,
        ]);
    }

    // =========================================================================
    // Passes de traitement
    // =========================================================================

    /** Retourne [separateur, header, mapping] depuis le fichier. */
    private function openAndReadHeader(string $path): array
    {
        $handle    = fopen($path, 'r');
        $firstLine = fgets($handle);
        rewind($handle);
        $sep = $this->detectSeparator($firstLine);

        $rawHeader = fgetcsv($handle, 0, $sep);
        fclose($handle);

        $header  = array_map('trim', $rawHeader ?: []);
        $mapping = $this->columnMapping ?? CsvImportController::buildMapping($header);

        return [$sep, $header, $mapping];
    }

    /** Passe 1 : compte les lignes retenues comme signal (sans écriture en base). */
    private function countSignalRows(string $path, string $sep, array $header, array $mapping): int
    {
        $handle = fopen($path, 'r');
        fgetcsv($handle, 0, $sep); // skip header

        $count = 0;
        while (($row = fgetcsv($handle, 0, $sep)) !== false) {
            if (count($row) < 2) {
                continue;
            }
            $data = CsvImportController::mapRow($row, $header, $mapping);
            if (CsvImportController::isSignalRow($data)) {
                $count++;
            }
        }

        fclose($handle);
        return $count;
    }

    /** Passe 2 : upsert de chaque ligne signal dans rcs_changes_2025. */
    private function processRows(string $path, string $sep, array $header, array $mapping, CsvImport $import): void
    {
        $handle = fopen($path, 'r');
        fgetcsv($handle, 0, $sep); // skip header

        $processedRows = 0;
        $skippedRows   = 0;
        $errorRows     = 0;
        $errorDetails  = [];
        $lineNumber    = 1;
        $batchBuffer   = [];
        $batchSize     = 100; // Upsert par lots de 100

        while (($row = fgetcsv($handle, 0, $sep)) !== false) {
            $lineNumber++;

            if (count($row) < 2) {
                $skippedRows++;
                continue;
            }

            $data = CsvImportController::mapRow($row, $header, $mapping);

            if (!CsvImportController::isSignalRow($data)) {
                $skippedRows++;
                continue;
            }

            $batchBuffer[] = ['line' => $lineNumber, 'data' => $data];

            if (count($batchBuffer) >= $batchSize) {
                [$ok, $err] = $this->flushBatch($batchBuffer, $import->id, $errorDetails);
                $processedRows += $ok;
                $errorRows     += $err;
                $batchBuffer    = [];

                // Mise à jour de la progression
                $import->update([
                    'processed_rows' => $processedRows,
                    'skipped_rows'   => $skippedRows,
                    'error_rows'     => $errorRows,
                ]);
            }
        }

        // Dernier lot partiel
        if (!empty($batchBuffer)) {
            [$ok, $err] = $this->flushBatch($batchBuffer, $import->id, $errorDetails);
            $processedRows += $ok;
            $errorRows     += $err;
        }

        fclose($handle);

        $import->update([
            'status'         => 'done',
            'processed_rows' => $processedRows,
            'skipped_rows'   => $skippedRows,
            'error_rows'     => $errorRows,
            'error_details'  => !empty($errorDetails) ? $errorDetails : null,
            'imported_at'    => now(),
        ]);
    }

    /**
     * Upserte un lot de lignes dans rcs_changes_2025.
     *
     * @param  array<array{line: int, data: array}>  $batch
     * @param  list<array{line: int, siren: string, error: string}>  $errorDetails
     * @return array{int, int}  [processed, errors]
     */
    private function flushBatch(array $batch, int $importId, array &$errorDetails): array
    {
        $processed = 0;
        $errors    = 0;

        foreach ($batch as $item) {
            $data = $item['data'];
            $line = $item['line'];

            try {
                $date = new \DateTime($data['date_changement']);

                RcsChange2025::updateOrCreate(
                    [
                        'siren'           => $data['siren'],
                        'date_changement' => $date->format('Y-m-d'),
                        'type_changement' => $data['type_changement'],
                    ],
                    [
                        'raison_sociale'    => $data['raison_sociale'] ?: null,
                        'ancien_dirigeant'  => $data['ancien_dirigeant'] ?: null,
                        'nouveau_dirigeant' => $data['nouveau_dirigeant'] ?: null,
                        'greffe'            => $data['greffe'] ?: null,
                        'raw_data'          => $data,
                        'import_batch_id'   => $importId,
                    ]
                );

                $processed++;
            } catch (\Throwable $e) {
                $errors++;
                $errorDetails[] = [
                    'line'  => $line,
                    'siren' => $data['siren'] ?? '?',
                    'error' => $e->getMessage(),
                ];

                Log::warning("ProcessCsvImportJob: erreur ligne {$line}", [
                    'siren' => $data['siren'] ?? '?',
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return [$processed, $errors];
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    private function detectSeparator(string $line): string
    {
        $counts = [
            ';'  => substr_count($line, ';'),
            ','  => substr_count($line, ','),
            "\t" => substr_count($line, "\t"),
        ];
        arsort($counts);
        return (string) array_key_first($counts);
    }
}
