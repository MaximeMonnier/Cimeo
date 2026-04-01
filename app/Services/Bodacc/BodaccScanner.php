<?php

namespace App\Services\Bodacc;

use App\Http\Integrations\Bodacc\BodaccConnector;
use App\Http\Integrations\Bodacc\GetBodaccAnnouncements;
use Illuminate\Support\Collection;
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
    ) {
    }

    /**
     * Scanner les annonces récentes de procédures collectives
     *
     * @param int $days Nombre de jours à scanner (par défaut 7)
     * @return Collection Collection de SIREN détectés
     */
    public function scanRecentProcedures(int $days = 7): Collection
    {
        $results   = collect();
        $startDate = now()->subDays($days)->format('Y-m-d');

        foreach (self::PROCEDURE_KEYWORDS as $keyword) {
            $sirens  = $this->searchByKeyword($keyword, $startDate);
            $results = $results->merge($sirens);
        }

        return $results->unique();
    }

    /**
     * Rechercher par mot-clé dans BODACC avec pagination complète
     *
     * @param string      $keyword   Mot-clé de recherche
     * @param string|null $startDate Date de début (format Y-m-d)
     * @return Collection
     */
    public function searchByKeyword(string $keyword, ?string $startDate = null): Collection
    {
        $searchQuery = $keyword;

        if ($startDate) {
            $searchQuery = "({$keyword}) AND dateparution >= {$startDate}";
        }

        $allResults     = collect();
        $start          = 0;
        $rows           = 100;
        $hasMoreResults = true;

        try {
            while ($hasMoreResults) {
                $request = new GetBodaccAnnouncements(
                    dataset: 'annonces-commerciales',
                    search: $searchQuery,
                    rows: $rows,
                    start: $start
                );

                $response = $this->connector->send($request);

                // Vérifier le statut HTTP avant de parser — une erreur 5xx peut retourner du JSON
                if (!$response->successful()) {
                    Log::warning("BODACC API error: HTTP {$response->status()} for keyword '{$keyword}'", [
                        'start' => $start,
                    ]);
                    break; // Arrêter la pagination, retourner ce qu'on a déjà récupéré
                }

                $data = $response->json();

                $records = $data['records'] ?? [];
                $nhits   = $data['nhits'] ?? 0;

                $pageResults = collect($records)->map(function ($record) {
                    $fields = $record['fields'] ?? [];
                    return $this->extractSiren($fields);
                })->filter();

                $allResults = $allResults->merge($pageResults);

                Log::info("BODACC pagination", [
                    'keyword'      => $keyword,
                    'start'        => $start,
                    'fetched'      => count($records),
                    'total'        => $nhits,
                    'sirens_found' => $allResults->count(),
                ]);

                $start         += $rows;
                $hasMoreResults = count($records) === $rows && $start < $nhits;

                // Sécurité : limite maximale pour éviter les boucles infinies
                if ($start > config('services.bodacc.max_records_per_scan', 10000)) {
                    Log::warning("BODACC pagination limit reached", [
                        'keyword' => $keyword,
                        'start'   => $start,
                    ]);
                    break;
                }

                if ($hasMoreResults) {
                    usleep(200000); // 200ms entre chaque requête
                }
            }

            return $allResults;

        } catch (\Throwable $e) {
            Log::error('Erreur lors du scan BODACC', [
                'keyword' => $keyword,
                'start'   => $start,
                'error'   => $e->getMessage(),
            ]);
            return $allResults; // Retourner ce qu'on a pu récupérer
        }
    }

    /**
     * Extraire le SIREN depuis un enregistrement BODACC
     * (le champ varie selon le type d'annonce)
     */
    private function extractSiren(array $fields): ?string
    {
        $possibleFields = ['registre', 'numeroImmatriculation', 'siren'];

        foreach ($possibleFields as $field) {
            if (!empty($fields[$field])) {
                $value = preg_replace('/[^0-9]/', '', $fields[$field]);
                if (strlen($value) >= 9) {
                    return substr($value, 0, 9);
                }
            }
        }

        return null;
    }

    /**
     * Scanner toutes les liquidations judiciaires récentes
     */
    public function scanLiquidations(int $days = 7): Collection
    {
        $startDate = now()->subDays($days)->format('Y-m-d');
        return $this->searchByKeyword('liquidation judiciaire', $startDate);
    }

    /**
     * Scanner tous les redressements judiciaires récents
     */
    public function scanJudicialRecoveries(int $days = 7): Collection
    {
        $startDate = now()->subDays($days)->format('Y-m-d');
        return $this->searchByKeyword('redressement judiciaire', $startDate);
    }
}
