<?php

namespace App\Services\Bodacc;

use App\Http\Integrations\Bodacc\BodaccConnector;
use App\Http\Integrations\Bodacc\GetBodaccAnnouncements;
use App\Models\BodaccSyncQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BodaccScanner
{
    /**
     * Mots-clés pour filtrer les procédures collectives dans BODACC
     */
    private const PROCEDURE_KEYWORDS = [
        'liquidation',
        'redressement',
        'sauvegarde',
        'procédure collective',
        'jugement',
    ];

    public function __construct(
        protected BodaccConnector $connector
    ) {}

    /**
     * Extraire le SIREN depuis un enregistrement BODACC
     * (le champ varie selon le type d'annonce)
     */
    private function extractSiren(array $fields): ?string
    {
        $possibleFields = ['registre', 'numeroImmatriculation', 'siren'];

        foreach ($possibleFields as $field) {
            if (! empty($fields[$field])) {
                $value = preg_replace('/[^0-9]/', '', $fields[$field]);
                if (strlen($value) >= 9) {
                    return substr($value, 0, 9);
                }
            }
        }

        return null;
    }

    /**
     * Scanner les procédures collectives et insérer les SIRENs en table de staging.
     *
     * Aucune liste de SIREN n'est accumulée en mémoire : chaque page de 100 annonces
     * est immédiatement upsertée en BDD puis abandonnée. La déduplication inter-keywords
     * est garantie par la contrainte unique (scan_history_id, siren) via INSERT IGNORE
     * (upsert avec colonnes vides).
     *
     * @param  int  $days  Nombre de jours à scanner en arrière
     * @param  int  $scanHistoryId  FK vers scan_histories.id pour regrouper les SIRENs
     * @return int Nombre de SIRENs uniques en attente de synchronisation
     */
    public function scanAndQueue(int $days, int $scanHistoryId): int
    {
        $startDate = now()->subDays($days)->format('Y-m-d');

        foreach (self::PROCEDURE_KEYWORDS as $keyword) {
            $this->searchByKeywordAndQueue($keyword, $startDate, $scanHistoryId);
        }

        return BodaccSyncQueue::forScan($scanHistoryId)->pending()->count();
    }

    /**
     * Paginer BODACC pour un mot-clé et upsert les SIRENs trouvés en staging.
     * Mémoire constante : seule la page courante (100 records) est en RAM.
     */
    private function searchByKeywordAndQueue(string $keyword, ?string $startDate, int $scanHistoryId): void
    {
        $searchQuery = $keyword;
        if ($startDate) {
            $searchQuery = "({$keyword}) AND dateparution >= {$startDate}";
        }

        $start = 0;
        $rows = 100;
        $hasMoreResults = true;
        $now = now();

        try {
            while ($hasMoreResults) {
                $request = new GetBodaccAnnouncements(
                    dataset: 'annonces-commerciales',
                    search: $searchQuery,
                    rows: $rows,
                    start: $start
                );

                $response = $this->connector->send($request);

                if (! $response->successful()) {
                    Log::warning("BODACC API error: HTTP {$response->status()} for keyword '{$keyword}'", [
                        'start' => $start,
                    ]);
                    break;
                }

                $data = $response->json();
                $records = $data['records'] ?? [];
                $nhits = $data['nhits'] ?? 0;

                // Extraire les SIRENs de cette page et les insérer en BDD immédiatement
                $toInsert = [];
                foreach ($records as $record) {
                    $siren = $this->extractSiren($record['fields'] ?? []);
                    if ($siren !== null) {
                        $toInsert[] = [
                            'scan_history_id' => $scanHistoryId,
                            'siren' => $siren,
                            'keyword' => $keyword,
                            'status' => 'pending',
                            'attempts' => 0,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }

                if (! empty($toInsert)) {
                    // upsert : si (scan_history_id, siren) existe déjà, ne rien écraser
                    // → le premier keyword qui découvre un SIREN "gagne" (keyword conservé)
                    DB::table('bodacc_sync_queue')->upsert(
                        $toInsert,
                        ['scan_history_id', 'siren'],
                        [] // aucune colonne à écraser en cas de doublon
                    );
                }

                Log::info('BODACC scanAndQueue pagination', [
                    'keyword' => $keyword,
                    'start' => $start,
                    'fetched' => \count($records),
                    'total' => $nhits,
                    'inserted' => \count($toInsert),
                ]);

                $start += $rows;
                $hasMoreResults = \count($records) === $rows && $start < $nhits;

                if ($start > config('services.bodacc.max_records_per_scan', 10000)) {
                    Log::warning('BODACC scanAndQueue: pagination limit reached', [
                        'keyword' => $keyword,
                        'start' => $start,
                    ]);
                    break;
                }

                if ($hasMoreResults) {
                    usleep(200000);
                }
            }
        } catch (\Throwable $e) {
            Log::error('Erreur lors du scanAndQueue BODACC', [
                'keyword' => $keyword,
                'start' => $start,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
