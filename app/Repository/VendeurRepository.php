<?php

namespace App\Repository;

use App\Services\NafService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class VendeurRepository
{
    private string $familleSql;

    public function __construct(private NafService $nafService)
    {
        $this->familleSql = $nafService->buildFamilleSQL('code_naf', withDot: false);
    }

    // =========================================================================
    // Dashboard
    // =========================================================================

    /**
     * Stats rapides du Module Vendeur — une seule requête SQL (Pattern 6).
     */
    public function getStats(): array
    {
        return Cache::remember('vendeur.stats.v2', 1800, function () {
            $scanYears    = $this->getModificationScanYears();
            $scanYearsStr = implode(',', $scanYears);

            // Une seule passe sur bodacc_scan :
            // – LEFT JOIN matérialisé pour exclure les cédants (remplace NOT IN corélé)
            // – scan_year IN (...) active l'index bodacc_scan_year_type_idx
            // – COUNT(DISTINCT CASE WHEN) remplace la double agrégation imbriquée
            $row = DB::selectOne("
                SELECT
                    COUNT(DISTINCT siren) AS total_vendeurs,
                    COUNT(DISTINCT CASE
                        WHEN lower_modif LIKE '%dirigeant%'
                          OR lower_modif LIKE '%administrat%'
                          OR lower_modif LIKE '%gérant%'
                        THEN siren
                    END) AS avec_changement_direction,
                    COUNT(DISTINCT CASE
                        WHEN lower_modif LIKE '%capital%'
                        THEN siren
                    END) AS avec_modification_capital,
                    COUNT(DISTINCT CASE
                        WHEN lower_modif LIKE '%siège%' OR lower_modif LIKE '%siege%'
                        THEN siren
                    END) AS avec_changement_siege
                FROM (
                    SELECT
                        m.siren,
                        LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.modificationsgenerales')), '')) AS lower_modif
                    FROM bodacc_scan AS m
                    LEFT JOIN (
                        SELECT DISTINCT siren AS cs
                        FROM bodacc_scan
                        WHERE type_annonce = 'cession_fonds'
                          AND scan_year IN (2024, 2025)
                          AND siren IS NOT NULL AND siren != ''
                    ) cessed ON cessed.cs = m.siren
                    WHERE m.type_annonce = 'modification'
                      AND m.scan_year IN ({$scanYearsStr})
                      AND m.date_publication >= DATE_SUB(NOW(), INTERVAL 24 MONTH)
                      AND m.siren IS NOT NULL AND m.siren != ''
                      AND cessed.cs IS NULL
                ) base
            ");

            $nbAcq = DB::table('bodacc_scan')
                ->whereIn('scan_year', [2024, 2025])
                ->where('type_annonce', 'cession_fonds')
                ->whereNotNull('bodacc_raw')
                ->whereRaw("JSON_EXTRACT(bodacc_raw, '$.fields.listepersonnes') IS NOT NULL")
                ->distinct('siren')
                ->count('siren');

            $total = (int) ($row->total_vendeurs ?? 0);

            return [
                'total_vendeurs'            => $total,
                'avec_changement_direction' => (int) ($row->avec_changement_direction ?? 0),
                'avec_modification_capital' => (int) ($row->avec_modification_capital ?? 0),
                'avec_changement_siege'     => (int) ($row->avec_changement_siege ?? 0),
                'nb_acquereurs'             => $nbAcq,
                'pct_direction'             => $total > 0 ? round(($row->avec_changement_direction / $total) * 100, 1) : 0.0,
                'pct_capital'               => $total > 0 ? round(($row->avec_modification_capital / $total) * 100, 1) : 0.0,
                'pct_siege'                 => $total > 0 ? round(($row->avec_changement_siege / $total) * 100, 1) : 0.0,
            ];
        });
    }

    /**
     * Top N vendeurs potentiels par nb de signaux (pour le Dashboard).
     */
    public function getTopVendeurs(int $limit = 10): Collection
    {
        return Cache::remember("vendeur.top_{$limit}.v2", 1800, function () use ($limit) {
            $scanYears = $this->getModificationScanYears();

            $cessionSub = DB::table('bodacc_scan')
                ->selectRaw('DISTINCT siren AS cs')
                ->where('type_annonce', 'cession_fonds')
                ->whereIn('scan_year', [2024, 2025])
                ->whereNotNull('siren')
                ->where('siren', '!=', '');

            $rows = DB::table('bodacc_scan AS m')
                ->leftJoinSub($cessionSub, 'cessed', fn ($j) => $j->on('cessed.cs', '=', 'm.siren'))
                ->select([
                    'm.siren',
                    DB::raw("MAX(COALESCE(
                        NULLIF(TRIM(m.raison_sociale), ''),
                        NULLIF(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.commercant')), ''),
                        JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.denomination'))
                    )) AS raison_sociale"),
                    DB::raw('MAX(m.code_naf) AS code_naf'),
                    DB::raw('MAX(m.date_naissance_dirigeant) AS date_naissance_dirigeant'),
                    DB::raw('MAX(m.nom_dirigeant) AS nom_dirigeant'),
                    DB::raw('LEFT(MAX(m.code_postal), 2) AS code_postal'),
                    DB::raw('COUNT(DISTINCT m.id) AS nb_signaux'),
                    DB::raw('MAX(m.date_publication) AS dernier_signal'),
                ])
                ->whereIn('m.scan_year', $scanYears)
                ->where('m.type_annonce', 'modification')
                ->where('m.date_publication', '>=', DB::raw('DATE_SUB(NOW(), INTERVAL 24 MONTH)'))
                ->whereNotNull('m.siren')
                ->where('m.siren', '!=', '')
                ->whereNull('cessed.cs')
                ->groupBy('m.siren')
                ->orderByDesc(DB::raw('COUNT(DISTINCT m.id)'))
                ->limit($limit)
                ->get();

            return $this->attachOpportunityData($rows);
        });
    }

    // =========================================================================
    // Vendeurs potentiels paginés
    // =========================================================================

    /**
     * Liste filtrée et paginée des vendeurs potentiels.
     *
     * @param array $filters keys: famille, departement, age_min, age_max, nb_signaux_min,
     *                             has_score, search, page, sort_by, sort_dir, per_page
     */
    public function getVendeursPotentiels(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        $page    = max(1, (int) ($filters['page'] ?? 1));
        $sortBy  = in_array($filters['sort_by'] ?? '', ['raison_sociale', 'nb_signaux', 'dernier_signal', 'age_dirigeant', 'score'])
            ? ($filters['sort_by'] ?? 'nb_signaux') : 'nb_signaux';
        $sortDir = ($filters['sort_dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        // Années couvertes par la fenêtre 24 mois — permet d'utiliser bodacc_scan_year_type_idx
        $scanYears = $this->getModificationScanYears();

        // Sous-requête SIRENs déjà cédés — matérialisée une fois (non corrélée), remplace NOT IN(subquery)
        $cessionSub = DB::table('bodacc_scan')
            ->selectRaw('DISTINCT siren AS cs')
            ->where('type_annonce', 'cession_fonds')
            ->whereIn('scan_year', [2024, 2025])
            ->whereNotNull('siren')
            ->where('siren', '!=', '');

        $query = DB::table('bodacc_scan AS m')
            ->leftJoin('companies AS c', function ($join) {
                $join->on('c.siren', '=', 'm.siren')
                     ->whereNull('c.deleted_at');
            })
            ->leftJoinSub(
                DB::table('company_valuations')
                    ->select([
                        'company_id',
                        DB::raw('MAX(valuation_median) AS valuation_median'),
                    ])
                    ->groupBy('company_id'),
                'cv',
                function ($join) {
                    $join->on('cv.company_id', '=', 'c.id');
                }
            )
            ->leftJoin('opportunity_scores AS os', 'os.company_id', '=', 'c.id')
            ->leftJoinSub($cessionSub, 'cessed', fn ($j) => $j->on('cessed.cs', '=', 'm.siren'))
            ->select([
                'm.siren',
                DB::raw("MAX(COALESCE(
                    NULLIF(TRIM(m.raison_sociale), ''),
                    NULLIF(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.commercant')), ''),
                    JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.denomination'))
                )) AS raison_sociale"),
                DB::raw('MAX(m.code_naf) AS code_naf'),
                DB::raw('MAX(m.date_naissance_dirigeant) AS date_naissance_dirigeant'),
                DB::raw('MAX(m.nom_dirigeant) AS nom_dirigeant'),
                DB::raw('MAX(m.fonction_dirigeant) AS fonction_dirigeant'),
                DB::raw('LEFT(MAX(m.code_postal), 2) AS code_postal'),
                DB::raw('COUNT(DISTINCT m.id) AS nb_signaux'),
                DB::raw('MAX(m.date_publication) AS dernier_signal'),
                DB::raw("GROUP_CONCAT(DISTINCT
                    CASE
                        WHEN LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.modificationsgenerales')), '')) LIKE '%dirigeant%'
                          OR LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.modificationsgenerales')), '')) LIKE '%administrat%'
                          OR LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.modificationsgenerales')), '')) LIKE '%gérant%'
                            THEN 'direction'
                        WHEN LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.modificationsgenerales')), '')) LIKE '%capital%'
                            THEN 'capital'
                        WHEN LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.modificationsgenerales')), '')) LIKE '%siège%'
                          OR LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.modificationsgenerales')), '')) LIKE '%siege%'
                            THEN 'siege'
                        WHEN LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.modificationsgenerales')), '')) LIKE '%activit%'
                            THEN 'activite'
                        ELSE 'autre'
                    END
                ORDER BY m.date_publication DESC SEPARATOR ','
                ) AS types_signaux"),
                // Données depuis la table companies + relations
                DB::raw('MAX(c.id) AS company_id'),
                DB::raw('MAX(c.health_status) AS health_status'),
                DB::raw('MAX(c.effectifs) AS effectifs'),
                DB::raw('MAX(cv.valuation_median) AS valuation_median'),
                DB::raw('MAX(os.score) AS opportunity_score'),
                DB::raw('MAX(os.level) AS opportunity_level'),
            ])
            ->whereIn('m.scan_year', $scanYears)
            ->where('m.type_annonce', 'modification')
            ->where('m.date_publication', '>=', DB::raw('DATE_SUB(NOW(), INTERVAL 24 MONTH)'))
            ->whereNotNull('m.siren')
            ->where('m.siren', '!=', '')
            ->whereNull('cessed.cs');

        // Filtre famille NAF
        if (!empty($filters['famille'])) {
            $query->whereRaw($this->familleSql . ' = ?', [$filters['famille']]);
        }

        // Filtre département (2 premiers chiffres du code postal)
        if (!empty($filters['departement'])) {
            $query->where('m.code_postal', 'LIKE', substr($filters['departement'], 0, 2) . '%');
        }

        // Filtre recherche texte
        if (!empty($filters['search'])) {
            $search = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($filters['search']));
            $query->where(function ($q) use ($search) {
                $q->where('m.raison_sociale', 'LIKE', "%{$search}%")
                  ->orWhere('m.siren', 'LIKE', "%{$search}%");
            });
        }

        // Filtre has_score : uniquement les SIRENs avec un score M&A (optimisé via JOIN)
        if (!empty($filters['has_score'])) {
            $query->whereNotNull('os.score');
        }

        $query->groupBy('m.siren');

        // HAVING : nb_signaux_min
        if (!empty($filters['nb_signaux_min'])) {
            $query->havingRaw('COUNT(DISTINCT m.id) >= ?', [(int) $filters['nb_signaux_min']]);
        }

        // HAVING : filtres âge dirigeant (format INPI "YYYY-MM")
        if (!empty($filters['age_min'])) {
            $query->havingRaw(
                "MAX(m.date_naissance_dirigeant) IS NOT NULL
                 AND TIMESTAMPDIFF(YEAR, STR_TO_DATE(CONCAT(MAX(m.date_naissance_dirigeant), '-01'), '%Y-%m-%d'), NOW()) >= ?",
                [(int) $filters['age_min']]
            );
        }
        if (!empty($filters['age_max'])) {
            $query->havingRaw(
                "MAX(m.date_naissance_dirigeant) IS NOT NULL
                 AND TIMESTAMPDIFF(YEAR, STR_TO_DATE(CONCAT(MAX(m.date_naissance_dirigeant), '-01'), '%Y-%m-%d'), NOW()) <= ?",
                [(int) $filters['age_max']]
            );
        }

        // ORDER BY dynamique
        match ($sortBy) {
            'raison_sociale' => $query
                ->orderByRaw("MAX(m.raison_sociale) IS NULL ASC, MAX(m.raison_sociale) {$sortDir}")
                ->orderByDesc(DB::raw('COUNT(DISTINCT m.id)')),
            'dernier_signal' => $query
                ->orderBy(DB::raw('MAX(m.date_publication)'), $sortDir)
                ->orderByDesc(DB::raw('COUNT(DISTINCT m.id)')),
            'age_dirigeant'  => $query->orderByRaw(
                $sortDir === 'desc'
                    // DESC âge = plus âgé en premier = naissance plus ancienne = date ASC
                    ? 'MAX(m.date_naissance_dirigeant) IS NULL ASC, MAX(m.date_naissance_dirigeant) ASC'
                    : 'MAX(m.date_naissance_dirigeant) IS NULL ASC, MAX(m.date_naissance_dirigeant) DESC'
            ),
            'score' => $query
                ->orderByRaw("MAX(os.score) IS NULL ASC, MAX(os.score) {$sortDir}")
                ->orderByDesc(DB::raw('COUNT(DISTINCT m.id)')),
            default => $query
                ->orderBy(DB::raw('COUNT(DISTINCT m.id)'), $sortDir)
                ->orderByDesc(DB::raw('MAX(m.date_publication)')),
        };

        $total = (clone $query)->count(DB::raw('DISTINCT m.siren'));

        $rows = (clone $query)
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();

        return new LengthAwarePaginator($rows, $total, $perPage, $page, [
            'path' => '/module-vendeur/vendeurs',
        ]);
    }

    // =========================================================================
    // Acheteurs actifs — données paginées
    // =========================================================================

    /**
     * Acquéreurs actifs identifiés dans les annonces BODACC cession_fonds, avec pagination.
     *
     * @param array $filters keys: year, famille, cession_type, type_personne, departement,
     *                             min_count, sort_by, sort_dir, per_page, page
     */
    public function getAcquereurs(array $filters): array
    {
        $year         = in_array((int) ($filters['year'] ?? 2025), [2024, 2025]) ? (int) ($filters['year'] ?? 2025) : 2025;
        $famille      = $filters['famille'] ?? '';
        $cessionType  = $filters['cession_type'] ?? null;
        $typePersonne = $filters['type_personne'] ?? '';
        $departement  = $filters['departement'] ?? '';
        $minCount     = max(1, (int) ($filters['min_count'] ?? 1));
        $sortBy       = in_array($filters['sort_by'] ?? '', ['nom', 'count', 'derniere_acquisition']) ? ($filters['sort_by'] ?? 'count') : 'count';
        $sortDir      = ($filters['sort_dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        $perPage      = in_array((int) ($filters['per_page'] ?? 25), [25, 50, 100]) ? (int) ($filters['per_page'] ?? 25) : 25;
        $page         = max(1, (int) ($filters['page'] ?? 1));

        // Cache l'agrégation complète sans limite (clé sans pagination/filtres runtime)
        $cacheKey = "vendeur.acquereurs_all_v2_{$year}_" . md5((string) $famille . ($cessionType ?? ''));

        $allAggregated = Cache::remember($cacheKey, 1800, function () use ($year, $famille, $cessionType) {
            $query = DB::table('bodacc_scan')
                ->where('scan_year', $year)
                ->where('type_annonce', 'cession_fonds')
                ->whereNotIn('sous_type', ['rectificatif', 'annulation'])
                ->whereNotNull('bodacc_raw')
                ->selectRaw("
                    JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.listepersonnes')) AS lp_str,
                    code_naf,
                    LEFT(code_postal, 2) AS dept,
                    date_publication AS date_pub
                ");

            if ($famille) {
                $query->whereRaw($this->familleSql . ' = ?', [$famille]);
            }
            if ($cessionType) {
                $query->where('cession_type', $cessionType);
            }

            $acquereurs = [];

            $query->orderBy('id')->chunk(2000, function ($rows) use (&$acquereurs) {
                foreach ($rows as $row) {
                    $lp = json_decode($row->lp_str ?? '', true);
                    if (!is_array($lp)) {
                        continue;
                    }
                    $personne = $lp['personne'] ?? null;
                    if (!$personne) {
                        continue;
                    }
                    $denom = trim($personne['denomination'] ?? '');
                    if ($denom === '') {
                        continue;
                    }
                    $siren        = str_replace(' ', '', $personne['numeroImmatriculation']['numeroIdentification'] ?? '');
                    $typePersonne = $personne['typePersonne'] ?? 'pm';

                    if ($siren !== '') {
                        $key = 'siren:' . $siren;
                    } else {
                        $normalizedDenom = mb_strtolower(trim(preg_replace('/\s+/', ' ', $denom)));
                        $key             = 'type:' . $typePersonne . '|denom:' . $normalizedDenom;
                    }

                    if (!isset($acquereurs[$key])) {
                        $acquereurs[$key] = [
                            'nom'                 => $denom,
                            'siren'               => $siren,
                            'type_personne'       => $typePersonne,
                            'count'               => 0,
                            'depts'               => [],
                            'premiere_acquisition'=> $row->date_pub,
                            'derniere_acquisition'=> $row->date_pub,
                        ];
                    }
                    $acquereurs[$key]['count']++;
                    if ($row->dept) {
                        $acquereurs[$key]['depts'][$row->dept] = ($acquereurs[$key]['depts'][$row->dept] ?? 0) + 1;
                    }
                    // Suivi des dates min/max
                    if ($row->date_pub) {
                        if ($acquereurs[$key]['premiere_acquisition'] === null || $row->date_pub < $acquereurs[$key]['premiere_acquisition']) {
                            $acquereurs[$key]['premiere_acquisition'] = $row->date_pub;
                        }
                        if ($acquereurs[$key]['derniere_acquisition'] === null || $row->date_pub > $acquereurs[$key]['derniere_acquisition']) {
                            $acquereurs[$key]['derniere_acquisition'] = $row->date_pub;
                        }
                    }
                }
            });

            // Tri par count DESC par défaut dans le cache
            usort($acquereurs, fn ($a, $b) => $b['count'] - $a['count']);

            return array_values(array_map(function ($a) {
                arsort($a['depts']);
                $a['top_departement'] = array_key_first($a['depts']) ?? null;
                $a['nb_departements'] = count($a['depts']);
                unset($a['depts']);
                return $a;
            }, $acquereurs));
        });

        // Filtres runtime (non mis en cache pour permettre des combinaisons)
        $filtered = array_values(array_filter($allAggregated, function ($a) use ($typePersonne, $departement, $minCount) {
            if ($typePersonne && $a['type_personne'] !== $typePersonne) {
                return false;
            }
            if ($departement && $a['top_departement'] !== $departement) {
                return false;
            }
            if ($a['count'] < $minCount) {
                return false;
            }
            return true;
        }));

        // Tri dynamique (par défaut déjà trié par count DESC dans le cache)
        if ($sortBy === 'nom') {
            usort($filtered, fn ($a, $b) => $sortDir === 'asc'
                ? strcmp($a['nom'], $b['nom'])
                : strcmp($b['nom'], $a['nom'])
            );
        } elseif ($sortBy === 'derniere_acquisition') {
            usort($filtered, fn ($a, $b) => $sortDir === 'asc'
                ? strcmp($a['derniere_acquisition'] ?? '', $b['derniere_acquisition'] ?? '')
                : strcmp($b['derniere_acquisition'] ?? '', $a['derniere_acquisition'] ?? '')
            );
        } elseif ($sortBy === 'count' && $sortDir === 'asc') {
            // Le cache est déjà DESC — inverser seulement si ASC demandé
            $filtered = array_reverse($filtered);
        }

        $total    = count($filtered);
        $offset   = ($page - 1) * $perPage;
        $pageData = array_values(array_slice($filtered, $offset, $perPage));

        // Lookup in_db uniquement pour la page courante
        $sirensPage = array_filter(array_column($pageData, 'siren'));
        $inDbPage   = $sirensPage
            ? DB::table('companies')->whereIn('siren', array_values($sirensPage))->whereNull('deleted_at')->pluck('siren')->flip()->all()
            : [];

        foreach ($pageData as &$row) {
            $row['in_db'] = $row['siren'] !== '' && isset($inDbPage[$row['siren']]);
        }
        unset($row);

        return [
            'data'         => $pageData,
            'total'        => $total,
            'per_page'     => $perPage,
            'current_page' => $page,
            'last_page'    => max(1, (int) ceil($total / $perPage)),
        ];
    }

    // =========================================================================
    // Fiches détail
    // =========================================================================

    /**
     * Détail complet d'un vendeur potentiel : toutes ses annonces de modification
     * + données de l'entreprise en base + score M&A + valorisation.
     *
     * @return array{
     *     siren: string, raison_sociale: string|null, code_naf: string|null,
     *     health_status: string|null, effectifs: int|null, code_postal: string|null,
     *     nom_dirigeant: string|null, fonction_dirigeant: string|null,
     *     date_naissance_dirigeant: string|null,
     *     capital_social: int|null, forme_juridique: string|null,
     *     inpi_enriched_at: string|null,
     *     company_id: int|null, opportunity_score: int|null, opportunity_level: string|null,
     *     valuation_median: float|null, signaux: list<array>
     * }|null
     */
    public function getVendeurDetail(string $siren): ?array
    {
        $rows = DB::table('bodacc_scan AS m')
            ->leftJoin('companies AS c', function ($join) {
                $join->on('c.siren', '=', 'm.siren')
                     ->whereNull('c.deleted_at');
            })
            ->leftJoin('opportunity_scores AS os', 'os.company_id', '=', 'c.id')
            ->leftJoinSub(
                DB::table('company_valuations')
                    ->select(['company_id', DB::raw('MAX(valuation_median) AS valuation_median')])
                    ->groupBy('company_id'),
                'cv',
                fn ($j) => $j->on('cv.company_id', '=', 'c.id')
            )
            ->select([
                'm.siren',
                DB::raw("COALESCE(
                    NULLIF(TRIM(m.raison_sociale), ''),
                    NULLIF(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.commercant')), ''),
                    JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.denomination'))
                ) AS raison_sociale"),
                'm.code_naf',
                'm.date_naissance_dirigeant',
                'm.nom_dirigeant',
                'm.fonction_dirigeant',
                'm.code_postal',
                'm.date_publication',
                'm.sous_type',
                'm.numero_annonce',
                DB::raw("JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.modificationsgenerales')) AS modif_generales"),
                // Depuis companies (enrichissement INPI)
                DB::raw('MAX(c.id) AS company_id'),
                DB::raw('MAX(c.capital) AS capital_social'),
                DB::raw('MAX(COALESCE(c.legal_form, c.forme_juridique_inpi)) AS forme_juridique'),
                DB::raw('MAX(c.health_status) AS health_status'),
                DB::raw('MAX(c.effectifs) AS effectifs'),
                DB::raw('MAX(c.inpi_enriched_at) AS inpi_enriched_at'),
                DB::raw('MAX(c.city) AS city'),
                // Score M&A
                DB::raw('MAX(os.score) AS opportunity_score'),
                DB::raw('MAX(os.level) AS opportunity_level'),
                // Valorisation
                DB::raw('MAX(cv.valuation_median) AS valuation_median'),
            ])
            ->where('m.siren', $siren)
            ->where('m.type_annonce', 'modification')
            ->groupBy([
                'm.siren', 'm.code_naf', 'm.date_naissance_dirigeant',
                'm.nom_dirigeant', 'm.fonction_dirigeant', 'm.code_postal',
                'm.date_publication', 'm.sous_type', 'm.numero_annonce',
                'm.raison_sociale', 'm.bodacc_raw',
            ])
            ->orderByDesc('m.date_publication')
            ->get();

        if ($rows->isEmpty()) {
            return null;
        }

        $first = $rows->first();

        // Classifie chaque signal via CessionsRepository (méthode public static)
        $signaux = $rows->map(function ($row) {
            $classified = \App\Repository\CessionsRepository::classifierModifBodacc(
                $row->sous_type,
                $row->modif_generales ?? ''
            );

            return [
                'date'           => $row->date_publication,
                'type'           => $classified['type'],
                'label'          => $classified['label'],
                'couleur'        => $classified['couleur'],
                'numero_annonce' => $row->numero_annonce,
                'detail'         => self::extractModifDetail($row->modif_generales),
            ];
        })->values()->all();

        return [
            'siren'                    => $first->siren,
            'raison_sociale'           => $first->raison_sociale,
            'code_naf'                 => $first->code_naf,
            'health_status'            => $first->health_status,
            'effectifs'                => $first->effectifs !== null ? (int) $first->effectifs : null,
            'code_postal'              => $first->code_postal,
            'nom_dirigeant'            => $first->nom_dirigeant,
            'fonction_dirigeant'       => $first->fonction_dirigeant,
            'date_naissance_dirigeant' => $first->date_naissance_dirigeant,
            'capital_social'           => $first->capital_social !== null ? (int) $first->capital_social : null,
            'forme_juridique'          => $first->forme_juridique,
            'inpi_enriched_at'         => $first->inpi_enriched_at,
            'annuaire_enriched'        => !empty($first->city),
            'company_id'               => $first->company_id !== null ? (int) $first->company_id : null,
            'opportunity_score'        => $first->opportunity_score !== null ? (int) $first->opportunity_score : null,
            'opportunity_level'        => $first->opportunity_level,
            'valuation_median'         => $first->valuation_median !== null ? (float) $first->valuation_median : null,
            'signaux'                  => $signaux,
        ];
    }

    /**
     * Détail complet d'un acheteur actif : toutes ses acquisitions BODACC
     * + stats agrégées + identité.
     *
     * @return array{
     *     identity: array{nom: string, siren: string, type_personne: string, in_db: bool},
     *     stats: array{total: int, premiere_acquisition: string|null, derniere_acquisition: string|null,
     *                  nb_departements: int, top_secteur: string|null},
     *     acquisitions: list<array{date_publication: string|null, cedant_siren: string|null,
     *                              cedant_raison_sociale: string|null, departement: string|null,
     *                              naf_famille: string|null, code_naf: string|null}>
     * }|null
     */
    public function getAcquereurDetail(string $siren): ?array
    {
        // listepersonnes est une chaîne JSON imbriquée dans bodacc_raw — JSON_EXTRACT ne peut pas
        // traverser ce champ en SQL. On pré-filtre avec LIKE puis on vérifie en PHP (même logique
        // que getAcquereurs).
        $candidates = DB::table('bodacc_scan')
            ->select([
                'siren AS cedant_siren',
                DB::raw("COALESCE(
                    NULLIF(TRIM(raison_sociale), ''),
                    NULLIF(JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.commercant')), ''),
                    JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.denomination'))
                ) AS cedant_raison_sociale"),
                'date_publication',
                DB::raw('LEFT(code_postal, 2) AS departement'),
                DB::raw($this->familleSql . ' AS naf_famille'),
                'code_naf',
                DB::raw("JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.listepersonnes')) AS lp_str"),
            ])
            ->where('type_annonce', 'cession_fonds')
            ->whereNotNull('bodacc_raw')
            ->where('bodacc_raw', 'like', '%' . $siren . '%')
            ->orderByDesc('date_publication')
            ->get();

        // Filtrage PHP : vérifier que le SIREN est bien celui de l'acquéreur
        $rows = $candidates->filter(function ($row) use ($siren) {
            $lp       = json_decode($row->lp_str ?? '', true);
            $personne = is_array($lp) ? ($lp['personne'] ?? null) : null;
            if (!$personne) {
                return false;
            }
            $actual = str_replace(' ', '', $personne['numeroImmatriculation']['numeroIdentification'] ?? '');
            return $actual === $siren;
        });

        if ($rows->isEmpty()) {
            return null;
        }

        // Extraire l'identité de l'acquéreur depuis la première annonce
        $nom          = $siren;
        $typePersonne = 'pm';

        foreach ($rows as $row) {
            $lp       = json_decode($row->lp_str ?? '', true);
            $personne = is_array($lp) ? ($lp['personne'] ?? null) : null;
            if ($personne) {
                $nom          = trim($personne['denomination'] ?? $siren);
                $typePersonne = $personne['typePersonne'] ?? 'pm';
                break;
            }
        }

        $company = DB::table('companies')
            ->where('siren', $siren)
            ->whereNull('deleted_at')
            ->select(['id', 'inpi_enriched_at', 'city', 'address', 'effectifs', 'naf_code', 'name'])
            ->first();

        $inDb = $company !== null;

        // Stats
        $dates      = $rows->pluck('date_publication')->filter()->sort()->values();
        $depts      = $rows->pluck('departement')->filter()->countBy()->sortDesc();
        $topSecteur = $rows->pluck('naf_famille')->filter()->countBy()->sortDesc()->keys()->first();

        $acquisitions = $rows->map(fn ($r) => [
            'date_publication'      => $r->date_publication,
            'cedant_siren'          => $r->cedant_siren,
            'cedant_raison_sociale' => $r->cedant_raison_sociale,
            'departement'           => $r->departement,
            'naf_famille'           => $r->naf_famille,
            'code_naf'              => $r->code_naf,
        ])->values()->all();

        return [
            'identity' => [
                'nom'                  => $nom,
                'siren'                => $siren,
                'type_personne'        => $typePersonne,
                'in_db'                => $inDb,
                'inpi_enriched_at'     => $company?->inpi_enriched_at ?? null,
                'annuaire_enriched'    => $inDb && !empty($company?->city),
                'raison_sociale_db'    => $company?->name ?? null,
                'effectifs'            => $company?->effectifs ?? null,
                'naf_code'             => $company?->naf_code ?? null,
            ],
            'stats' => [
                'total'                => count($acquisitions),
                'premiere_acquisition' => $dates->first(),
                'derniere_acquisition' => $dates->last(),
                'nb_departements'      => $depts->count(),
                'top_secteur'          => $topSecteur,
            ],
            'acquisitions' => $acquisitions,
        ];
    }

    // =========================================================================
    // Données filtres
    // =========================================================================

    public function getDistinctFamilles(): array
    {
        return Cache::remember('vendeur.familles.v1', 3600, function () {
            return DB::table('bodacc_scan')
                ->where('type_annonce', 'modification')
                ->where('date_publication', '>=', DB::raw('DATE_SUB(NOW(), INTERVAL 24 MONTH)'))
                ->whereNotNull('code_naf')
                ->where('code_naf', '!=', '')
                ->selectRaw($this->familleSql . ' AS famille')
                ->distinct()
                ->orderBy('famille')
                ->pluck('famille')
                ->filter()
                ->values()
                ->toArray();
        });
    }

    public function getDistinctDepartements(): array
    {
        return Cache::remember('vendeur.departements.v1', 3600, function () {
            return DB::table('bodacc_scan')
                ->where('type_annonce', 'modification')
                ->where('date_publication', '>=', DB::raw('DATE_SUB(NOW(), INTERVAL 24 MONTH)'))
                ->whereNotNull('code_postal')
                ->where('code_postal', '!=', '')
                ->selectRaw('LEFT(code_postal, 2) AS departement')
                ->distinct()
                ->orderBy('departement')
                ->pluck('departement')
                ->filter()
                ->values()
                ->toArray();
        });
    }

    // =========================================================================
    // Helpers privés
    // =========================================================================

    /**
     * Années couvertes par la fenêtre de 24 mois — permet d'utiliser bodacc_scan_year_type_idx.
     */
    private function getModificationScanYears(): array
    {
        $minYear = (int) now()->subMonths(24)->format('Y');
        $maxYear = (int) now()->format('Y');
        return range($minYear, $maxYear);
    }

    private static function extractModifDetail(?string $raw): ?string
    {
        if (!$raw) return null;
        $decoded = json_decode($raw, true);
        if (is_array($decoded) && isset($decoded['descriptif'])) {
            return mb_substr(trim($decoded['descriptif']), 0, 200);
        }
        return mb_substr(trim($raw), 0, 200);
    }

    private function attachOpportunityData(Collection $rows): Collection
    {
        $sirens = $rows->pluck('siren')->filter()->unique()->values()->toArray();

        if (empty($sirens)) {
            return $rows->map(function ($row) {
                $row->company_id        = null;
                $row->opportunity_score = null;
                $row->opportunity_level = null;
                return $row;
            });
        }

        $oppMap = DB::table('companies')
            ->leftJoin('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
            ->whereNull('companies.deleted_at')
            ->where('companies.is_target', true)
            ->whereIn('companies.siren', $sirens)
            ->select([
                'companies.siren',
                'companies.id as company_id',
                'opportunity_scores.score as opportunity_score',
                'opportunity_scores.level as opportunity_level',
            ])
            ->get()
            ->keyBy('siren');

        return $rows->map(function ($row) use ($oppMap) {
            $opp = $oppMap[$row->siren] ?? null;
            $row->company_id        = $opp?->company_id;
            $row->opportunity_score = $opp?->opportunity_score;
            $row->opportunity_level = $opp?->opportunity_level;
            return $row;
        });
    }

}
