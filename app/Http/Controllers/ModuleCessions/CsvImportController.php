<?php

namespace App\Http\Controllers\ModuleCessions;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\ApiResponds;
use App\Jobs\ProcessCsvImportJob;
use App\Models\CsvImport;
use App\Models\RcsChange2025;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CsvImportController extends Controller
{
    use ApiResponds;
    // Types de changement retenus comme signaux de cession
    private const SIGNAL_TYPES = [
        'changement_gerant',
        'nomination_dirigeant',
        'changement_associe',
        'modification_capital',
        'dissolution',
        'mise_en_liquidation',
        // Radiations (exports INPI / Datainfogreffe "entreprises radiées")
        'radiation',
        'radie',
        'radiee',
        'radié',
        'radiée',
    ];

    // Candidats de colonnes pour chaque champ cible.
    // La comparaison normalise les noms (espaces/tirets → underscores, lowercase)
    // donc "Date radiation" matche "date_radiation", "Dénomination" matche "denomination", etc.
    private const COLUMN_MAP = [
        'siren'             => ['siren', 'numero_siren'],
        'raison_sociale'    => ['denomination', 'dénomination', 'denomination_sociale', 'raison_sociale', 'nom'],
        'type_changement'   => ['type', 'nature', 'type_acte', 'statut', 'etat'],
        'date_changement'   => ['date', 'date_effet', 'date_changement', 'date_acte', 'date_depot', 'date_enregistrement', 'date_greffe', 'date_publication', 'date_radiation', 'date_immatriculation'],
        'ancien_dirigeant'  => ['ancien_gerant', 'ancien_dirigeant'],
        'nouveau_dirigeant' => ['nouveau_gerant', 'nouveau_dirigeant'],
        'greffe'            => ['greffe', 'tribunal'],
    ];

    // =========================================================================
    // POST /api/module-cessions/csv/analyze
    // Analyse le CSV en mémoire — aucune écriture en base.
    // =========================================================================

    public function analyze(Request $request): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt|max:204800', // max 200 MB
        ]);

        $file   = $request->file('file');
        $handle = fopen($file->getRealPath(), 'r');

        if (!$handle) {
            return $this->apiError('Impossible de lire le fichier.', 422);
        }

        // Détection du séparateur
        $firstLine = fgets($handle);
        rewind($handle);
        $sep = $this->detectSeparator($firstLine);

        // En-tête
        $rawHeader = fgetcsv($handle, 0, $sep);
        if (!$rawHeader) {
            fclose($handle);
            return $this->apiError('CSV vide ou en-tête manquant.', 422);
        }

        // Trim + supprime le BOM UTF-8 (EF BB BF) parfois présent sur le 1er caractère
        $header = array_map(function (string $col): string {
            $col = trim($col);
            if (str_starts_with($col, "\xEF\xBB\xBF")) {
                $col = substr($col, 3);
            }
            return $col;
        }, $rawHeader);
        $mapping = $this->buildMapping($header);

        if ($mapping['siren'] === null) {
            fclose($handle);
            return $this->apiError(
                'Colonne SIREN introuvable. Colonnes trouvées : ' . implode(', ', $header) . '. Colonnes acceptées : siren, numero_siren.',
                422
            );
        }

        if ($mapping['date_changement'] === null) {
            fclose($handle);
            return $this->apiError(
                'Colonne date introuvable. Colonnes trouvées : ' . implode(', ', $header)
                . '. Colonnes acceptées : ' . implode(', ', self::COLUMN_MAP['date_changement']) . '.',
                422
            );
        }

        // Parcours streaming du CSV
        $totalRows    = 0;
        $detectedRows = 0;
        $ignoredRows  = 0;
        $preview      = [];
        $toCheckDups  = []; // [ siren => [ [date, type], ... ] ]

        while (($row = fgetcsv($handle, 0, $sep)) !== false) {
            if (count($row) < 2) {
                continue;
            }

            $totalRows++;
            $data = $this->mapRow($row, $header, $mapping);

            if ($this->isSignalRow($data)) {
                $detectedRows++;

                if (count($preview) < 10) {
                    $preview[] = $data;
                }

                $siren = $data['siren'];
                if (!isset($toCheckDups[$siren])) {
                    $toCheckDups[$siren] = [];
                }
                $toCheckDups[$siren][] = [
                    'date' => $data['date_changement'],
                    'type' => $data['type_changement'],
                ];
            } else {
                $ignoredRows++;
            }
        }

        fclose($handle);

        $duplicateRows = $this->countDuplicates($toCheckDups);

        return $this->apiSuccess([
            'total_rows'       => $totalRows,
            'detected_rows'    => $detectedRows,
            'ignored_rows'     => $ignoredRows,
            'duplicate_rows'   => $duplicateRows,
            'columns_detected' => $header,
            'column_mapping'   => $mapping,
            'preview'          => $preview,
        ]);
    }

    // =========================================================================
    // POST /api/module-cessions/csv/import
    // Crée le job d'import en arrière-plan.
    // =========================================================================

    public function import(Request $request): JsonResponse
    {
        $request->validate([
            'file'           => 'required|file|mimes:csv,txt|max:51200',
            'column_mapping' => 'sometimes|array',
        ]);

        $file     = $request->file('file');
        $filename = $file->getClientOriginalName();

        // Stocke le fichier pour le traitement différé
        $path = $file->store('csv_imports', 'local');

        $csvImport = CsvImport::create([
            'filename'       => $filename,
            'source'         => 'dataInfogreffe',
            'status'         => 'pending',
            'total_rows'     => 0,
            'processed_rows' => 0,
            'skipped_rows'   => 0,
            'error_rows'     => 0,
        ]);

        ProcessCsvImportJob::dispatch(
            $csvImport->id,
            $path,
            $request->input('column_mapping')
        );

        return $this->apiSuccess([
            'id'     => $csvImport->id,
            'status' => 'pending',
        ]);
    }

    // =========================================================================
    // GET /api/module-cessions/csv/import/{id}/status
    // =========================================================================

    public function status(int $id): JsonResponse
    {
        $import = CsvImport::findOrFail($id);

        $pct = $import->total_rows > 0
            ? round(($import->processed_rows + $import->skipped_rows + $import->error_rows) / $import->total_rows * 100)
            : 0;

        return $this->apiSuccess([
            'id'             => $import->id,
            'status'         => $import->status,
            'total_rows'     => $import->total_rows,
            'processed_rows' => $import->processed_rows,
            'skipped_rows'   => $import->skipped_rows,
            'error_rows'     => $import->error_rows,
            'error_details'  => $import->error_details,
            'pct_complete'   => min(100, $pct),
            'imported_at'    => $import->imported_at,
        ]);
    }

    // =========================================================================
    // DELETE /api/module-cessions/csv/import/{id}
    // Rollback : supprime les lignes importées + marque l'import rolled_back.
    // =========================================================================

    public function rollback(int $id): JsonResponse
    {
        $import = CsvImport::findOrFail($id);

        if (!in_array($import->status, ['done', 'failed'], true)) {
            return $this->apiError('Seuls les imports terminés (done/failed) peuvent être annulés.', 422);
        }

        DB::transaction(function () use ($import) {
            RcsChange2025::where('import_batch_id', $import->id)->delete();
            $import->update(['status' => 'rolled_back']);
        });

        return $this->apiSuccess([], 'Import annulé. Les données ont été supprimées.');
    }

    // =========================================================================
    // GET /api/module-cessions/csv/history
    // =========================================================================

    public function history(): JsonResponse
    {
        $imports = CsvImport::orderBy('created_at', 'desc')
            ->get([
                'id', 'filename', 'source', 'status',
                'total_rows', 'processed_rows', 'skipped_rows', 'error_rows',
                'imported_at', 'created_at',
            ]);

        return $this->apiSuccess(['data' => $imports]);
    }

    // =========================================================================
    // Helpers privés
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

    /**
     * Construit le mapping colonne-cible → colonne-CSV.
     * Normalise les noms : espaces/tirets → underscores, mb_strtolower.
     * Permet de matcher "Date radiation" → "date_radiation", "Dénomination" → "denomination", etc.
     */
    public static function buildMapping(array $header): array
    {
        $normalize = fn(string $s): string => str_replace([' ', '-', '.'], '_', mb_strtolower(trim($s)));

        $normalized = array_map($normalize, $header);
        $mapping    = [];

        foreach (self::COLUMN_MAP as $target => $candidates) {
            $found = null;
            foreach ($candidates as $candidate) {
                $idx = array_search($normalize($candidate), $normalized, true);
                if ($idx !== false) {
                    $found = $header[$idx];
                    break;
                }
            }
            $mapping[$target] = $found;
        }

        return $mapping;
    }

    /** Extrait les champs d'une ligne CSV selon le mapping. */
    public static function mapRow(array $row, array $header, array $mapping): array
    {
        $indexed = array_combine($header, array_pad($row, count($header), null));

        return [
            'siren'             => $mapping['siren']             ? trim((string) ($indexed[$mapping['siren']] ?? ''))             : '',
            'raison_sociale'    => $mapping['raison_sociale']    ? trim((string) ($indexed[$mapping['raison_sociale']] ?? ''))    : null,
            'type_changement'   => $mapping['type_changement']   ? trim((string) ($indexed[$mapping['type_changement']] ?? ''))   : '',
            'date_changement'   => $mapping['date_changement']   ? trim((string) ($indexed[$mapping['date_changement']] ?? ''))   : '',
            'ancien_dirigeant'  => $mapping['ancien_dirigeant']  ? trim((string) ($indexed[$mapping['ancien_dirigeant']] ?? ''))  : null,
            'nouveau_dirigeant' => $mapping['nouveau_dirigeant'] ? trim((string) ($indexed[$mapping['nouveau_dirigeant']] ?? '')) : null,
            'greffe'            => $mapping['greffe']            ? trim((string) ($indexed[$mapping['greffe']] ?? ''))            : null,
        ];
    }

    /** Retourne true si la ligne doit être importée (signal de cession). */
    public static function isSignalRow(array $data): bool
    {
        // SIREN : exactement 9 chiffres
        if (!preg_match('/^\d{9}$/', $data['siren'])) {
            return false;
        }

        // Date obligatoire + année 2025
        if (empty($data['date_changement'])) {
            return false;
        }

        $date = self::parseDate($data['date_changement']);
        if ($date === null || $date->format('Y') !== '2025') {
            return false;
        }

        // Type de changement dans la liste des signaux (mb_strtolower pour les accents)
        $type = str_replace([' ', '-'], '_', mb_strtolower($data['type_changement']));
        foreach (self::SIGNAL_TYPES as $signal) {
            if ($type === $signal || str_contains($type, $signal)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Parse une date en gérant les formats ISO (YYYY-MM-DD) et français (DD/MM/YYYY).
     * Retourne null si la date est invalide.
     */
    private static function parseDate(string $value): ?\DateTime
    {
        // Format français JJ/MM/AAAA (ex: 15/01/2025)
        $date = \DateTime::createFromFormat('d/m/Y', $value);
        if ($date !== false) {
            return $date;
        }
        // Format JJ/MM/AAAA HH:MM:SS
        $date = \DateTime::createFromFormat('d/m/Y H:i:s', $value);
        if ($date !== false) {
            return $date;
        }
        // Fallback : laisser DateTime inférer (gère ISO 8601, YYYY-MM-DD, etc.)
        try {
            return new \DateTime($value);
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * Compte les doublons en interrogeant la DB par batch de sirens.
     *
     * @param array<string, list<array{date: string, type: string}>> $bySiren
     */
    private function countDuplicates(array $bySiren): int
    {
        if (empty($bySiren)) {
            return 0;
        }

        $count       = 0;
        $sirenChunks = array_chunk(array_keys($bySiren), 500);

        foreach ($sirenChunks as $chunk) {
            $existing = RcsChange2025::whereIn('siren', $chunk)
                ->get(['siren', 'date_changement', 'type_changement']);

            foreach ($existing as $row) {
                $siren = $row->siren;
                $date  = $row->date_changement?->format('Y-m-d');
                $type  = $row->type_changement;

                if (!isset($bySiren[$siren])) {
                    continue;
                }

                foreach ($bySiren[$siren] as $toCheck) {
                    if ($toCheck['date'] === $date && $toCheck['type'] === $type) {
                        $count++;
                    }
                }
            }
        }

        return $count;
    }
}
