<?php

namespace App\Services;

use App\Http\Integrations\Bodacc\BodaccScanConnector;
use App\Http\Integrations\Bodacc\GetBodaccScanPage;
use App\Http\Integrations\Insee\GetInseeSirene;
use App\Http\Integrations\Insee\InseeConnector;
use App\Models\BodaccScan2025;
use App\Models\BodaccScan;
use App\Models\BodaccScanJob;
use App\Services\Insee\InseeService;
use Illuminate\Support\Facades\Log;

/**
 * Scan BODACC par année — BODACC A (ventes et cessions) et B (modifications, radiations).
 *
 * ⚠️ Les procédures collectives sont HORS périmètre : elles sont traitées par `BodaccScanner`.
 *
 * Ce service compose `BodaccScanConnector` (sans cache) et `InseeService` — il ne les modifie pas.
 */
class BodaccScanService
{
    /**
     * Types de scan → code exact du champ `familleavis` de l'API BODACC (codes courts
     * minuscules, PAS les labels affichés). `creation` et `dpc` sont hors périmètre,
     * `collective` est géré par `BodaccScanner`.
     */
    public const SCAN_TYPES = [
        'bodacc_a'       => 'vente',
        'bodacc_b_modif' => 'modification',
        'bodacc_b_rad'   => 'radiation',
    ];

    /** familleavis API (code) → valeur enum type_annonce en base (bodacc_scan_2025) */
    public const FAMILLE_TO_ENUM = [
        'vente'        => 'cession_fonds',
        'modification' => 'modification',
        'radiation'    => 'radiation',
    ];

    private int $currentYear = 0;

    public function __construct(
        protected BodaccScanConnector $bodaccConnector,
        protected InseeService        $inseeService,
        protected InseeConnector      $inseeConnector,
        protected NafService          $naf,
        protected int                 $rowsPerPage = 100
    ) {}

    // API publique

    /**
     * Point d'entrée : scan d'une année complète, mois par mois.
     *
     * ⚠️ Le découpage mensuel n'est pas cosmétique : l'API BODACC (ODS v1) plafonne à
     * 10 000 résultats par requête (`start + rows ≤ 10 000`). Mois par mois, on reste sous
     * ~100 pages, loin de la limite.
     *
     * Checkpoint encodé `month * 1000 + page` (1001 = janvier p.1, 3000 = mars terminé).
     *
     * @param  callable|null $onProgress  fn(string $type, int $page, int $totalPages, int $processed, int $errors, int $month, int $created, int $updated)
     * @param  int|null      $onlyMonth   Si défini (1-12), ne scanne que ce mois (ignore le checkpoint de départ)
     * @return array{total_processed: int, total_created: int, total_updated: int, total_errors: int, year: int, type: string}
     */
    public function scanYear(
        int      $year,
        string   $type = 'all',
        bool     $dryRun = false,
        ?callable $onProgress = null,
        ?int     $onlyMonth = null
    ): array {
        $this->currentYear = $year;

        $scanTypes      = $type === 'all' ? array_keys(self::SCAN_TYPES) : [$type];
        $totalProcessed = 0;
        $totalCreated   = 0;
        $totalUpdated   = 0;
        $totalErrors    = 0;

        foreach ($scanTypes as $scanType) {
            $job = $this->ensureJobRecord($scanType);

            // Déjà complété → on saute (sauf si un mois spécifique est demandé)
            if ($job->status === 'done' && $onlyMonth === null) {
                Log::info("BodaccScan: type {$scanType}/{$year} déjà complété, ignoré.");
                if ($onProgress) {
                    $onProgress($scanType, 0, 0, 0, 0, 0, 0, 0);
                }
                continue;
            }

            // ⚠️ Un scan ciblé sur un mois ne doit RIEN laisser derrière lui dans le job : ni
            // statut, ni checkpoint, ni compteurs cumulés. Sans cette photo restaurée en
            // `finally`, repasser sur août rembobinerait le checkpoint de l'année à septembre
            // (`saveCheckpoint`) et laisserait le job en `running`. C'est ce qui permet au cron
            // quotidien de rafraîchir les derniers mois d'une année déjà `done` sans détruire son
            // état de reprise — voir `BodaccScanYearCommand`, option `--refresh`.
            $snapshot = $onlyMonth === null ? null : [
                'status'              => $job->status,
                'last_page_processed' => $job->last_page_processed,
                'total_pages'         => $job->total_pages,
                'total_records_found' => $job->total_records_found,
                'started_at'          => $job->started_at,
                'completed_at'        => $job->completed_at,
                'error_message'       => $job->error_message,
            ];

            ['month' => $startMonth, 'page' => $startPage] = $this->resumeFrom($scanType);

            // Si un mois spécifique est demandé, ignorer le checkpoint de départ
            $loopStart = $onlyMonth ?? $startMonth;
            $loopEnd   = $onlyMonth ?? 12;

            $job->update([
                'status'     => 'running',
                'started_at' => $job->started_at ?? now(),
            ]);

            try {
                for ($month = $loopStart; $month <= $loopEnd; $month++) {
                    $dateMin = sprintf('%d-%02d-01', $year, $month);
                    $dateMax = date('Y-m-t', mktime(0, 0, 0, $month, 1, $year));

                    // Reprendre depuis le checkpoint seulement si pas de mois forcé
                    $page       = ($onlyMonth === null && $month === $startMonth) ? $startPage : 1;
                    $totalPages = null;

                    do {
                        $result     = $this->fetchBodaccPage($scanType, $page, $dateMin, $dateMax);
                        $records    = $result['records'];
                        $totalPages = $result['total_pages'];

                        // Mise à jour cumulative des totaux du job (première page de chaque mois)
                        if ($page === 1) {
                            $job->increment('total_records_found', $result['nhits']);
                            $job->increment('total_pages', $totalPages);
                        }

                        $pageProcessed = 0;
                        $pageErrors    = 0;
                        $pageCreated   = 0;
                        $pageUpdated   = 0;

                        foreach ($records as $record) {
                            try {
                                $parsed = $this->parseAnnonce($record);
                                if ($parsed === null) {
                                    continue;
                                }

                                if (!$dryRun) {
                                    $wasCreated = $this->upsertAnnonce($parsed);
                                    if ($wasCreated) {
                                        $pageCreated++;
                                        $totalCreated++;
                                    } else {
                                        $pageUpdated++;
                                        $totalUpdated++;
                                    }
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

                        $this->saveCheckpoint($scanType, $month, $page);

                        if ($onProgress) {
                            $onProgress($scanType, $page, $totalPages, $pageProcessed, $pageErrors, $month, $pageCreated, $pageUpdated);
                        }

                        $page++;

                        // Rate limit : 500ms entre chaque requête BODACC
                        if ($page <= ($totalPages ?? 0) && !empty($records)) {
                            usleep(500_000);
                        }

                    } while ($page <= ($totalPages ?? 0) && !empty($records));

                    // Checkpoint : mois terminé → pointer vers mois suivant
                    $this->saveCheckpoint($scanType, $month + 1, 0);

                    Log::info("BodaccScan: mois {$month}/{$year} terminé pour {$scanType}", [
                        'total_processed' => $totalProcessed,
                        'created'         => $totalCreated,
                        'updated'         => $totalUpdated,
                    ]);
                }

                // Marquer comme terminé seulement si on a scanné toute l'année
                if (!$dryRun && $onlyMonth === null) {
                    $job->update(['status' => 'done', 'completed_at' => now(), 'error_message' => null]);
                }

            } catch (\Throwable $e) {
                // Un mois ciblé qui échoue ne fait pas échouer l'ANNÉE : le job décrit l'avancement
                // du scan intégral, pas celui d'une passe de rafraîchissement. L'erreur est loggée.
                if ($onlyMonth === null) {
                    $job->update([
                        'status'        => 'failed',
                        'error_message' => $e->getMessage(),
                    ]);
                }
                Log::error("BodaccScan: scan échoué pour {$scanType}/{$year}", [
                    'error' => $e->getMessage(),
                    'month' => $onlyMonth,
                ]);
            } finally {
                // ⚠️ Restauration par le QUERY BUILDER, pas par `$job->update()`. `saveCheckpoint()`
                // écrit `last_page_processed` en base sans passer par le modèle : l'attribut de
                // `$job` vaut donc toujours l'ancienne valeur, et Eloquent, ne voyant aucun
                // changement, n'émettrait AUCUN UPDATE sur cette colonne. Le statut, lui, était
                // bien restauré (il transite par le modèle) — d'où une restauration à moitié
                // silencieuse : job `done` mais checkpoint rembobiné.
                if ($snapshot !== null) {
                    BodaccScanJob::whereKey($job->getKey())->update($snapshot);
                }
            }
        }

        return [
            'total_processed' => $totalProcessed,
            'total_created'   => $totalCreated,
            'total_updated'   => $totalUpdated,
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

                // Log systématique pour déboguer les réponses vides
                Log::info("BodaccScan API", [
                    'type'         => $type,
                    'familleavis'  => $familleAvis,
                    'page'         => $page,
                    'start'        => $start,
                    'nhits'        => $nhits,
                    'total_pages'  => $totalPages,
                    'records'      => count($records),
                    'http_status'  => $response->status(),
                ]);

                // Quand nhits=0, logger les premiers champs de réponse pour diagnostic
                if ($nhits === 0 && $page === 1) {
                    Log::warning("BodaccScan: 0 résultats pour {$type}/{$dateMin}/{$dateMax}", [
                        'response_keys' => array_keys($data),
                        'raw_excerpt'   => substr(json_encode($data), 0, 500),
                    ]);
                }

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
     * Parse un enregistrement brut BODACC vers le format bodacc_scan.
     * Retourne null si le SIREN est absent ou le type non reconnu.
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

        [$prixCession, $sirenAcheteur, $nomAcheteur, $categorieVente] = $typeAnnonce === 'cession_fonds'
            ? $this->extractCessionData($fields)
            : [null, null, null, null];

        return [
            'siren'                    => $siren,
            'raison_sociale'           => $this->truncate($fields['denomination'] ?? $fields['nomprenom'] ?? null, 255),
            'type_annonce'             => $typeAnnonce,
            'sous_type'                => $this->truncate($fields['typeavis'] ?? null, 100),
            'date_publication'         => $datePublication,
            'numero_annonce'           => $this->truncate($fields['publicationavis'] ?? $fields['numeroannonce'] ?? null, 50),
            'tribunal'                 => $this->truncate($fields['tribunal'] ?? $fields['nomgreffe'] ?? null, 150),
            // Format canonique pointé, comme partout ailleurs — ce scan tourne chaque nuit,
            // c'est lui qui ferait réapparaître le format mixte.
            // ⚠️ `truncate` conservé PAR-DESSUS : `code_naf` est un `varchar(6)` et le mode strict
            //    rejette (ne tronque pas) une valeur plus longue. `toCanonical()` rend inchangée
            //    toute chaîne qui n'est pas un code — un « NON RENSEIGNÉ » venu du BODACC ferait
            //    donc échouer le scan de la nuit au lieu d'être stocké tronqué.
            'code_naf'                 => $this->truncate($this->naf->toCanonical($fields['activiteprincipaleetablissement'] ?? null), 6),
            'tranche_effectif'         => $this->truncate($fields['trancheeffectif'] ?? null, 10),
            'adresse_siege'            => $this->truncate($this->buildAdresse($fields), 500),
            'code_postal'              => $this->extractCodePostal($fields),
            'forme_juridique'          => $this->truncate($fields['categoriejuridique'] ?? null, 100),
            'date_creation_entreprise' => $fields['datecreationunitelegale'] ?? null,
            'bodacc_raw'               => $raw,
            'scan_year'                => $this->currentYear ?: 2025,
            'source'                   => 'bodacc_' . ($this->currentYear ?: 2025),
            'prix_cession'             => $prixCession,
            'siren_acheteur'           => $sirenAcheteur,
            'nom_acheteur'             => $nomAcheteur,
            'categorie_vente'          => $categorieVente,
        ];
    }

    /**
     * Insère ou met à jour un enregistrement dans bodacc_scan.
     * Clé unique : (siren, type_annonce, date_publication, scan_year).
     *
     * @return bool true si créé, false si mis à jour
     */
    public function upsertAnnonce(array $parsed): bool
    {
        $record = BodaccScan::updateOrCreate(
            [
                'siren'            => $parsed['siren'],
                'type_annonce'     => $parsed['type_annonce'],
                'date_publication' => $parsed['date_publication'],
                'scan_year'        => $parsed['scan_year'] ?? ($this->currentYear ?: 2025),
            ],
            $parsed
        );

        return $record->wasRecentlyCreated;
    }

    /**
     * Enrichit les enregistrements `bodacc_scan` d'un SIREN via l'API INSEE (SIRENE).
     * Idempotent : aucun appel API si `enriched_at` est déjà renseigné.
     *
     * @param int $year Année à cibler, ignorée si $allYears.
     */
    public function enrichWithSirene(string $siren, int $year = 0, bool $allYears = false): void
    {
        if (!$allYears) {
            $year = $year ?: ($this->currentYear ?: 2025);
        }

        // Pas d'appel si toutes les lignes concernées sont déjà enrichies
        $checkQuery = BodaccScan::where('siren', $siren)->whereNull('enriched_at');
        if (!$allYears) {
            $checkQuery->where('scan_year', $year);
        }
        if (!$checkQuery->exists()) {
            return;
        }

        try {
            // Appel structuré via InseeService existant
            $dto = $this->inseeService->fetch($siren);

            // Appel raw via InseeConnector pour sirene_raw (servi du cache 24h si InseeService a déjà appelé)
            $rawResponse = $this->inseeConnector->send(new GetInseeSirene($siren));
            $raw         = $rawResponse->json();
            $httpStatus  = $rawResponse->status();

            // ⚠️ Ne JAMAIS marquer enriched_at sur une erreur transitoire (429 rate-limit, 5xx).
            // bodacc:enrich-sirene ne re-traite QUE whereNull('enriched_at') : une ligne marquée
            // enriched_at sur un 429 est figée à jamais sans code_naf → "Non classé".
            // Seuls 200 (données réelles) et 404 (SIREN définitivement absent) sont des réponses finales.
            if ($httpStatus !== 200 && $httpStatus !== 404) {
                Log::warning("BodaccScan: SIRENE HTTP {$httpStatus} pour {$siren} — non marqué enriched_at (sera re-tenté)", [
                    'siren'  => $siren,
                    'status' => $httpStatus,
                ]);
                return;
            }

            $uniteLegale = $raw['uniteLegale'] ?? [];
            $periode     = $uniteLegale['periodesUniteLegale'][0] ?? [];

            $denomination = $this->truncate(
                $periode['denominationUniteLegale']
                    ?? $uniteLegale['denominationUniteLegale']
                    ?? ($dto->name !== 'N/A' ? $dto->name : null),
                255
            );

            $updateQuery = BodaccScan::where('siren', $siren)->whereNull('enriched_at');
            if (!$allYears) {
                $updateQuery->where('scan_year', $year);
            }

            $updateQuery->update([
                'raison_sociale'           => \Illuminate\Support\Facades\DB::raw(
                    'COALESCE(raison_sociale, ' . \Illuminate\Support\Facades\DB::connection()->getPdo()->quote($denomination ?? '') . ')'
                ),
                // `truncate` conservé par-dessus `toCanonical()` — cf. `parseAnnonce()` : varchar(6)
                // + mode strict, une valeur non-code plus longue ferait échouer l'enrichissement.
                'code_naf'                 => $this->truncate($this->naf->toCanonical(
                    $periode['activitePrincipaleUniteLegale'] ?? $dto->activity
                ), 6),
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
     * Persiste le checkpoint dans `bodacc_scan_jobs` — encodage `month * 1000 + page`
     * (2005 = février p.5 en cours ; 3000 = mars à démarrer depuis p.1).
     *
     * @param int $month Mois courant (1-12), ou mois suivant si $page = 0 (mois terminé)
     * @param int $page  Page traitée dans ce mois (0 = démarrage du mois)
     */
    public function saveCheckpoint(string $type, int $month, int $page): void
    {
        BodaccScanJob::where('scan_year', $this->currentYear)
            ->where('type_annonce', $type)
            ->update(['last_page_processed' => $month * 1000 + $page]);
    }

    /**
     * Décode le checkpoint (`month * 1000 + page`) en mois + page de reprise.
     * 0 → mois 1 p.1 ; 1005 → mois 1 p.6 ; 2000 → mois 2 p.1 ; ≥ 13000 → année terminée.
     *
     * @return array{month: int, page: int}
     */
    public function resumeFrom(string $type): array
    {
        $job = BodaccScanJob::where('scan_year', $this->currentYear)
            ->where('type_annonce', $type)
            ->whereNotIn('status', ['done'])
            ->first();

        if (!$job || (int) $job->last_page_processed === 0) {
            return ['month' => 1, 'page' => 1];
        }

        $encoded   = (int) $job->last_page_processed;
        $month     = intdiv($encoded, 1000);
        $lastPage  = $encoded % 1000;

        if ($lastPage === 0) {
            // Mois $month à démarrer depuis le début
            return ['month' => $month, 'page' => 1];
        }

        // Reprendre à la page suivante dans le même mois
        return ['month' => $month, 'page' => $lastPage + 1];
    }

    /**
     * Vérifie si tous les types de scan d'une année sont complets.
     * Utilisé par bodacc:backfill pour le --skip-existing.
     */
    public function isYearComplete(int $year): bool
    {
        foreach (array_keys(self::SCAN_TYPES) as $scanType) {
            $job = BodaccScanJob::where('scan_year', $year)
                ->where('type_annonce', $scanType)
                ->first();

            if (!$job || $job->status !== 'done') {
                return false;
            }
        }

        return true;
    }

    // Méthodes privées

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

    /**
     * Extrait le prix, l'acquéreur et la catégorie de vente depuis fields BODACC.
     *
     * @return array{int|null, string|null, string|null, string|null}  [prix, siren_acheteur, nom_acheteur, categorie_vente]
     */
    private function extractCessionData(array $fields): array
    {
        $prix            = null;
        $sirenAcheteur   = null;
        $nomAcheteur     = null;
        $categorieVente  = null;

        // Catégorie de vente depuis acte.vente
        $acte = $fields['acte'] ?? null;
        if (is_string($acte)) {
            $acte = json_decode($acte, true);
        }
        if (is_array($acte)) {
            $cat = $acte['vente']['categorieVente'] ?? null;
            if ($cat) {
                $categorieVente = $this->truncate($cat, 150);
            }
        }

        // Prix depuis listeetablissements.origineFonds
        $etabs = $fields['listeetablissements'] ?? null;
        if (is_string($etabs)) {
            $etabs = json_decode($etabs, true);
        }
        if (is_array($etabs)) {
            $etab = $etabs['etablissement'] ?? null;
            if ($etab) {
                $origines = isset($etab['origineFonds'])
                    ? [$etab['origineFonds']]
                    : (is_array($etab) ? array_column($etab, 'origineFonds') : []);

                foreach ($origines as $texte) {
                    if (!is_string($texte)) {
                        continue;
                    }
                    if (preg_match('/([\d][\d\s]*(?:[,\.]\d+)?)\s*(?:euro|EUR|€)/i', $texte, $m)) {
                        $clean = preg_replace('/\s/', '', $m[1]);
                        $clean = str_replace(',', '.', $clean);
                        $val   = (int) round((float) $clean);
                        if ($val > 0 && $val < 500_000_000) {
                            $prix = $val;
                            break;
                        }
                    }
                }
            }
        }

        // Acquéreur depuis listepersonnes
        $lp = $fields['listepersonnes'] ?? null;
        if (is_string($lp)) {
            $lp = json_decode($lp, true);
        }
        if (is_array($lp)) {
            $personne = $lp['personne'] ?? null;
            if (is_array($personne)) {
                // Tableau de personnes — prendre la première
                if (isset($personne[0])) {
                    $personne = $personne[0];
                }
                $sirenRaw = $personne['numeroImmatriculation']['numeroIdentification'] ?? null;
                if ($sirenRaw) {
                    $siren = preg_replace('/\s+/', '', $sirenRaw);
                    if (preg_match('/^\d{9}$/', $siren)) {
                        $sirenAcheteur = $siren;
                        $nomAcheteur   = $this->truncate(
                            $personne['denomination']
                                ?? trim(($personne['prenom'] ?? '') . ' ' . ($personne['nom'] ?? ''))
                                ?: null,
                            255
                        );
                    }
                }
            }
        }

        return [$prix, $sirenAcheteur, $nomAcheteur, $categorieVente];
    }
}
