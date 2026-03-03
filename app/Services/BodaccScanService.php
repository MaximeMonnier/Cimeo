<?php

namespace App\Services;

use App\Http\Integrations\Bodacc\BodaccConnector;
use App\Http\Integrations\Bodacc\GetBodaccScanPage;
use App\Http\Integrations\Insee\GetInseeSirene;
use App\Http\Integrations\Insee\InseeConnector;
use App\Models\BodaccScan2025;
use App\Models\BodaccScanJob;
use App\Services\Insee\InseeService;
use Illuminate\Support\Facades\Log;

/**
 * Service de scan BODACC par année — BODACC A et B uniquement.
 *
 * Périmètre :
 *   BODACC A  → "Ventes et cessions" (cession_fonds, vente_fonds, location_gerance, apport_fonds)
 *   BODACC B  → "Créations et modifications diverses" (changements de dirigeants, capital...)
 *   BODACC B  → "Radiations" (dissolution, radiation)
 *
 * Hors périmètre :
 *   Procédures collectives (redressement, liquidation, sauvegarde) → traités par BodaccScanner existant.
 *
 * Ce service COMPOSE BodaccConnector et InseeService — il ne les modifie pas.
 */
class BodaccScanService
{
    // -------------------------------------------------------------------------
    // Constantes de types de scan → familleavis API BODACC
    // -------------------------------------------------------------------------

    /** Types de scan disponibles → valeur du champ familleavis dans l'API BODACC */
    public const SCAN_TYPES = [
        'bodacc_a'       => 'Ventes et cessions',
        'bodacc_b_modif' => 'Créations et modifications diverses',
        'bodacc_b_rad'   => 'Radiations',
    ];

    /** familleavis API → valeur enum type_annonce en base (bodacc_scan_2025) */
    public const FAMILLE_TO_ENUM = [
        'Ventes et cessions'                  => 'cession_fonds',
        'Créations et modifications diverses' => 'modification',
        'Radiations'                          => 'radiation',
    ];

    private int $currentYear = 0;

    public function __construct(
        protected BodaccConnector $bodaccConnector,
        protected InseeService    $inseeService,
        protected InseeConnector  $inseeConnector,
        protected int             $rowsPerPage = 100
    ) {}

    // =========================================================================
    // API publique
    // =========================================================================

    /**
     * Point d'entrée : scan d'une année complète, par type.
     * Lit le checkpoint et reprend si interrompu (--resume implicite via BodaccScanJob).
     *
     * @param  int           $year     Année à scanner (ex: 2025)
     * @param  string        $type     'all' | 'bodacc_a' | 'bodacc_b_modif' | 'bodacc_b_rad'
     * @param  bool          $dryRun   Si true, ne fait aucun upsert en base
     * @param  callable|null $onProgress  fn(string $type, int $page, int $totalPages, int $processed, int $errors)
     * @return array{total_processed: int, total_errors: int, year: int, type: string}
     */
    public function scanYear(
        int      $year,
        string   $type = 'all',
        bool     $dryRun = false,
        ?callable $onProgress = null
    ): array {
        $this->currentYear = $year;

        $dateMin    = "{$year}-01-01";
        $dateMax    = "{$year}-12-31";
        $scanTypes  = $type === 'all' ? array_keys(self::SCAN_TYPES) : [$type];

        $totalProcessed = 0;
        $totalErrors    = 0;

        foreach ($scanTypes as $scanType) {
            $job = $this->ensureJobRecord($scanType);

            // Déjà complété → on saute
            if ($job->status === 'done') {
                Log::info("BodaccScan: type {$scanType}/{$year} déjà complété, ignoré.");
                if ($onProgress) {
                    $onProgress($scanType, 0, 0, 0, 0);
                }
                continue;
            }

            $startPage = $this->resumeFrom($scanType);
            $job->update([
                'status'     => 'running',
                'started_at' => $job->started_at ?? now(),
            ]);

            try {
                $page       = $startPage;
                $totalPages = null; // Inconnu jusqu'à la première requête

                do {
                    $result     = $this->fetchBodaccPage($scanType, $page, $dateMin, $dateMax);
                    $records    = $result['records'];
                    $totalPages = $result['total_pages'];

                    // Mise à jour du job avec les totaux (une seule fois)
                    if ($page === $startPage) {
                        $job->update([
                            'total_records_found' => $result['nhits'],
                            'total_pages'         => $totalPages,
                        ]);
                    }

                    $pageProcessed = 0;
                    $pageErrors    = 0;

                    foreach ($records as $record) {
                        try {
                            $parsed = $this->parseAnnonce($record);
                            if ($parsed === null) {
                                continue;
                            }

                            if (!$dryRun) {
                                $this->upsertAnnonce($parsed);
                            }

                            $pageProcessed++;
                            $totalProcessed++;
                        } catch (\Throwable $e) {
                            $pageErrors++;
                            $totalErrors++;
                            Log::warning('BodaccScan: erreur parse record', [
                                'record' => $record['recordid'] ?? 'unknown',
                                'error'  => $e->getMessage(),
                            ]);
                        }
                    }

                    $this->saveCheckpoint($scanType, $page);

                    if ($onProgress) {
                        $onProgress($scanType, $page, $totalPages, $pageProcessed, $pageErrors);
                    }

                    $page++;

                    // Rate limit : 500ms entre chaque requête BODACC
                    if ($page <= $totalPages && !empty($records)) {
                        usleep(500_000);
                    }

                } while ($page <= ($totalPages ?? 1) && !empty($records));

                if (!$dryRun) {
                    $job->update(['status' => 'done', 'completed_at' => now()]);
                }

            } catch (\Throwable $e) {
                $job->update([
                    'status'        => 'failed',
                    'error_message' => $e->getMessage(),
                ]);
                Log::error("BodaccScan: scan échoué pour {$scanType}/{$year}", [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return [
            'total_processed' => $totalProcessed,
            'total_errors'    => $totalErrors,
            'year'            => $year,
            'type'            => $type,
        ];
    }

    /**
     * Requête paginée API BODACC.
     * Rate limit géré par l'appelant (scanYear).
     * Retry automatique : 3 tentatives avec backoff exponentiel.
     *
     * @return array{records: array, nhits: int, total_pages: int, page: int}
     * @throws \RuntimeException après 3 échecs
     */
    public function fetchBodaccPage(
        string $type,
        int    $page,
        string $dateMin,
        string $dateMax
    ): array {
        $familleAvis  = self::SCAN_TYPES[$type] ?? null;
        $start        = ($page - 1) * $this->rowsPerPage;
        $lastException = null;

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                $request  = new GetBodaccScanPage(
                    dateMin:    $dateMin,
                    dateMax:    $dateMax,
                    familleAvis: $familleAvis,
                    rows:       $this->rowsPerPage,
                    start:      $start
                );

                $response = $this->bodaccConnector->send($request);
                $data     = $response->json();

                $nhits      = (int) ($data['nhits'] ?? 0);
                $records    = $data['records'] ?? [];
                $totalPages = $nhits > 0 ? (int) ceil($nhits / $this->rowsPerPage) : 0;

                return [
                    'records'     => $records,
                    'nhits'       => $nhits,
                    'total_pages' => $totalPages,
                    'page'        => $page,
                ];

            } catch (\Throwable $e) {
                $lastException = $e;
                Log::warning("BodaccScan: tentative {$attempt}/3 échouée", [
                    'type'  => $type,
                    'page'  => $page,
                    'error' => $e->getMessage(),
                ]);

                if ($attempt < 3) {
                    sleep(2 * $attempt); // backoff : 2s, puis 4s
                }
            }
        }

        throw new \RuntimeException(
            "API BODACC inaccessible après 3 tentatives : {$lastException->getMessage()}",
            0,
            $lastException
        );
    }

    /**
     * Parse un enregistrement brut BODACC vers le format bodacc_scan_2025.
     * Retourne null si le SIREN est absent ou le type non reconnu.
     *
     * Champs extraits depuis record['fields'] :
     *   registre / denomination / familleavis / typeavis / dateparution /
     *   tribunal / publicationavis / cp / ville / categoriejuridique /
     *   activiteprincipaleetablissement
     *
     * @param  array $raw  Enregistrement brut (un élément de records[])
     * @return array|null  Tableau prêt pour upsertAnnonce, ou null si invalide
     */
    public function parseAnnonce(array $raw): ?array
    {
        $fields = $raw['fields'] ?? [];

        $siren = $this->extractSiren($fields);
        if ($siren === null) {
            return null;
        }

        $familleAvis = $fields['familleavis'] ?? '';
        $typeAnnonce = self::FAMILLE_TO_ENUM[$familleAvis] ?? null;
        if ($typeAnnonce === null) {
            return null;
        }

        $datePublication = $fields['dateparution'] ?? null;
        if ($datePublication === null) {
            return null;
        }

        return [
            'siren'                    => $siren,
            'raison_sociale'           => $this->truncate($fields['denomination'] ?? $fields['nomprenom'] ?? null, 255),
            'type_annonce'             => $typeAnnonce,
            'sous_type'                => $this->truncate($fields['typeavis'] ?? null, 100),
            'date_publication'         => $datePublication,
            'numero_annonce'           => $this->truncate($fields['publicationavis'] ?? $fields['numeroannonce'] ?? null, 50),
            'tribunal'                 => $this->truncate($fields['tribunal'] ?? $fields['nomgreffe'] ?? null, 150),
            'code_naf'                 => $this->truncate($fields['activiteprincipaleetablissement'] ?? null, 6),
            'tranche_effectif'         => $this->truncate($fields['trancheeffectif'] ?? null, 10),
            'adresse_siege'            => $this->truncate($this->buildAdresse($fields), 500),
            'code_postal'              => $this->extractCodePostal($fields),
            'forme_juridique'          => $this->truncate($fields['categoriejuridique'] ?? null, 100),
            'date_creation_entreprise' => $fields['datecreationunitelegale'] ?? null,
            'bodacc_raw'               => $raw,
            'source'                   => 'bodacc_2025',
        ];
    }

    /**
     * Insère ou met à jour un enregistrement dans bodacc_scan_2025.
     * Clé unique : (siren, type_annonce, date_publication).
     */
    public function upsertAnnonce(array $parsed): void
    {
        BodaccScan2025::updateOrCreate(
            [
                'siren'            => $parsed['siren'],
                'type_annonce'     => $parsed['type_annonce'],
                'date_publication' => $parsed['date_publication'],
            ],
            $parsed
        );
    }

    /**
     * Enrichit tous les enregistrements bodacc_scan_2025 pour un SIREN donné
     * via le SireneService existant (INSEE).
     *
     * Idempotent : aucun appel API si enriched_at est déjà renseigné pour ce SIREN.
     * Un seul appel API par SIREN même si plusieurs lignes existent (dates/types différents).
     */
    public function enrichWithSirene(string $siren): void
    {
        // Pas d'appel si déjà enrichi pour ce SIREN
        if (BodaccScan2025::where('siren', $siren)->whereNotNull('enriched_at')->exists()) {
            return;
        }

        try {
            // Appel structuré via InseeService existant
            $dto = $this->inseeService->fetch($siren);

            // Appel raw via InseeConnector pour sirene_raw (servi du cache 24h si InseeService a déjà appelé)
            $rawResponse = $this->inseeConnector->send(new GetInseeSirene($siren));
            $raw         = $rawResponse->json();

            $uniteLegale = $raw['uniteLegale'] ?? [];
            $periode     = $uniteLegale['periodesUniteLegale'][0] ?? [];

            BodaccScan2025::where('siren', $siren)
                ->whereNull('enriched_at')
                ->update([
                    'code_naf'                 => $this->truncate(
                        $periode['activitePrincipaleUniteLegale'] ?? $dto->activity,
                        6
                    ),
                    'tranche_effectif'         => $uniteLegale['trancheEffectifsUniteLegale']
                                                  ?? ($dto->effectifs !== null ? (string) $dto->effectifs : null),
                    'forme_juridique'          => $this->truncate(
                        $periode['categorieJuridiqueUniteLegale'] ?? null,
                        100
                    ),
                    'date_creation_entreprise' => $uniteLegale['dateCreationUniteLegale'] ?? $dto->creationDate,
                    'sirene_raw'               => json_encode($raw),
                    'enriched_at'              => now(),
                ]);

        } catch (\Throwable $e) {
            Log::warning("BodaccScan: enrichissement INSEE échoué pour {$siren}", [
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Persiste le checkpoint dans bodacc_scan_jobs.
     * Permet la reprise sur interruption.
     */
    public function saveCheckpoint(string $type, int $page): void
    {
        BodaccScanJob::where('scan_year', $this->currentYear)
            ->where('type_annonce', $type)
            ->update(['last_page_processed' => $page]);
    }

    /**
     * Retourne la prochaine page à traiter (last_page_processed + 1).
     * Retourne 1 s'il n'existe pas de checkpoint.
     */
    public function resumeFrom(string $type): int
    {
        $job = BodaccScanJob::where('scan_year', $this->currentYear)
            ->where('type_annonce', $type)
            ->whereNotIn('status', ['done'])
            ->first();

        if (!$job || $job->last_page_processed === 0) {
            return 1;
        }

        return $job->last_page_processed + 1;
    }

    // =========================================================================
    // Méthodes privées
    // =========================================================================

    private function ensureJobRecord(string $scanType): BodaccScanJob
    {
        return BodaccScanJob::firstOrCreate(
            ['scan_year' => $this->currentYear, 'type_annonce' => $scanType],
            ['status' => 'pending', 'last_page_processed' => 0]
        );
    }

    private function extractSiren(array $fields): ?string
    {
        foreach (['siren', 'registre', 'numeroImmatriculation'] as $field) {
            if (!empty($fields[$field])) {
                $digits = preg_replace('/[^0-9]/', '', (string) $fields[$field]);
                if (strlen($digits) >= 9) {
                    return substr($digits, 0, 9);
                }
            }
        }
        return null;
    }

    private function buildAdresse(array $fields): ?string
    {
        $parts = array_filter([
            $fields['numerovoie'] ?? null,
            $fields['typevoie']   ?? null,
            $fields['nomvoie']    ?? null,
            $fields['cp']         ?? null,
            $fields['ville']      ?? null,
        ]);

        if (!empty($parts)) {
            return implode(' ', $parts);
        }

        return $fields['adresseSiegeSocial'] ?? null;
    }

    private function extractCodePostal(array $fields): ?string
    {
        if (!empty($fields['cp'])) {
            return substr(preg_replace('/[^0-9]/', '', $fields['cp']), 0, 5) ?: null;
        }

        // Fallback : chercher un code postal dans l'adresse
        $adresse = $fields['adresseSiegeSocial'] ?? $fields['ville'] ?? '';
        if (preg_match('/\b(\d{5})\b/', (string) $adresse, $m)) {
            return $m[1];
        }

        return null;
    }

    private function truncate(?string $value, int $maxLength): ?string
    {
        if ($value === null) {
            return null;
        }
        return mb_strlen($value) > $maxLength ? mb_substr($value, 0, $maxLength) : $value;
    }
}
