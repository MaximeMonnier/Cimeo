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
        $results = collect();
        $startDate = now()->subDays($days)->format('Y-m-d');

        // Scanner avec différents mots-clés
        foreach (self::PROCEDURE_KEYWORDS as $keyword) {
            $sirens = $this->searchByKeyword($keyword, $startDate);
            $results = $results->merge($sirens);
        }

        // Retourner les SIREN uniques
        return $results->unique();
    }

    /**
     * Rechercher par mot-clé dans BODACC avec pagination complète
     *
     * @param string $keyword Mot-clé de recherche
     * @param string|null $startDate Date de début (format Y-m-d)
     * @return Collection
     */
    public function searchByKeyword(string $keyword, ?string $startDate = null): Collection
    {
        $searchQuery = $keyword;

        // Ajouter un filtre de date si fourni
        if ($startDate) {
            $searchQuery = "({$keyword}) AND dateparution >= {$startDate}";
        }

        $allResults = collect();
        $start = 0;
        $rows = 100; // Nombre de résultats par page
        $hasMoreResults = true;

        try {
            // Paginer à travers tous les résultats
            while ($hasMoreResults) {
                $request = new GetBodaccAnnouncements(
                    dataset: 'annonces-commerciales',
                    search: $searchQuery,
                    rows: $rows,
                    start: $start
                );

                $response = $this->connector->send($request);
                $data = $response->json();

                $records = $data['records'] ?? [];
                $nhits = $data['nhits'] ?? 0; // Nombre total de résultats

                // Extraire les SIREN de cette page
                $pageResults = collect($records)->map(function ($record) {
                    $fields = $record['fields'] ?? [];
                    return $this->extractSiren($fields);
                })->filter(); // Retirer les nulls

                $allResults = $allResults->merge($pageResults);

                // Log de progression
                Log::info("BODACC pagination", [
                    'keyword' => $keyword,
                    'start' => $start,
                    'fetched' => count($records),
                    'total' => $nhits,
                    'sirens_found' => $allResults->count()
                ]);

                // Vérifier s'il reste des résultats
                $start += $rows;
                $hasMoreResults = count($records) === $rows && $start < $nhits;

                // Sécurité : limite maximale pour éviter les boucles infinies
                if ($start > 10000) {
                    Log::warning("BODACC pagination limit reached", [
                        'keyword' => $keyword,
                        'start' => $start
                    ]);
                    break;
                }

                // Petit délai pour ne pas surcharger l'API
                if ($hasMoreResults) {
                    usleep(200000); // 200ms entre chaque requête
                }
            }

            return $allResults;

        } catch (\Exception $e) {
            Log::error('Erreur lors du scan BODACC', [
                'keyword' => $keyword,
                'start' => $start,
                'error' => $e->getMessage()
            ]);
            return $allResults; // Retourner ce qu'on a pu récupérer
        }
    }

    /**
     * Extraire le SIREN d'un enregistrement BODACC
     *
     * @param array $fields
     * @return string|null
     */
    private function extractSiren(array $fields): ?string
    {
        // Le SIREN peut être dans différents champs selon le type d'annonce
        $possibleFields = ['registre', 'numeroImmatriculation', 'siren'];

        foreach ($possibleFields as $field) {
            if (!empty($fields[$field])) {
                // Extraire uniquement les 9 premiers chiffres (SIREN)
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
     *
     * @param int $days Nombre de jours
     * @return Collection
     */
    public function scanLiquidations(int $days = 7): Collection
    {
        $startDate = now()->subDays($days)->format('Y-m-d');
        return $this->searchByKeyword('liquidation judiciaire', $startDate);
    }

    /**
     * Scanner tous les redressements judiciaires récents
     *
     * @param int $days Nombre de jours
     * @return Collection
     */
    public function scanJudicialRecoveries(int $days = 7): Collection
    {
        $startDate = now()->subDays($days)->format('Y-m-d');
        return $this->searchByKeyword('redressement judiciaire', $startDate);
    }
}
