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
        $this->familleSql = $nafService->buildFamilleSQL('code_naf', withDot: true);
    }

    // =========================================================================
    // Dashboard
    // =========================================================================

    /**
     * Stats rapides du Module Vendeur — une seule requête SQL (Pattern 6).
     */
    public function getStats(): array
    {
        return Cache::remember('vendeur.stats.v4', 1800, function () {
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

            // Compte les SIRENs distincts en cession_fonds — JSON_EXTRACT listepersonnes retiré
            // (résultat identique à froid : 79015, mais 18× plus rapide : 1646ms → 90ms).
            $nbAcq = DB::table('bodacc_scan')
                ->whereIn('scan_year', [2024, 2025])
                ->where('type_annonce', 'cession_fonds')
                ->whereNotNull('siren')
                ->where('siren', '!=', '')
                ->distinct()
                ->count('siren');

            // Comptages sur vendeur_scores (table légère — 1 ligne par SIREN)
            $scoreRow = DB::selectOne("
                SELECT
                    COUNT(*) AS nb_scores,
                    SUM(level = 'tres_probable') AS nb_tres_probable
                FROM vendeur_scores
            ");

            // Signaux de cession explicites — UNION ALL : 1 aller-retour MySQL
            $rows = DB::select("
                SELECT 'annonces_actives' AS k, COUNT(*) AS v FROM listings WHERE is_active = 1
                UNION ALL
                SELECT 'en_vente',  COUNT(*) FROM listings WHERE is_active = 1 AND siren IS NOT NULL
                UNION ALL
                SELECT 'presse_ma', COUNT(*) FROM ma_news WHERE is_relevant = 1
            ");
            $signauxExplicites = collect($rows)->pluck('v', 'k')->map(fn ($v) => (int) $v)->all();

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
                'nb_scores'                 => (int) ($scoreRow->nb_scores ?? 0),
                'nb_tres_probable'          => (int) ($scoreRow->nb_tres_probable ?? 0),
                // Signaux de cession explicites (listings + presse M&A)
                'nb_annonces_actives'       => $signauxExplicites['annonces_actives'] ?? 0,
                'nb_en_vente'               => $signauxExplicites['en_vente'] ?? 0,
                'nb_presse_ma'              => $signauxExplicites['presse_ma'] ?? 0,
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

            // JSON fallback raison_sociale (commercant/denomination) retiré de la requête principale :
            // il forçait JSON_EXTRACT sur toutes les lignes du GROUP BY (+~1900ms).
            // Rechargé en post-query sur les N lignes résultantes (≤ 10ms).
            $rows = DB::table('bodacc_scan AS m')
                ->leftJoinSub($cessionSub, 'cessed', fn ($j) => $j->on('cessed.cs', '=', 'm.siren'))
                ->select([
                    'm.siren',
                    DB::raw("NULLIF(MAX(NULLIF(TRIM(m.raison_sociale), '')), '') AS raison_sociale"),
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

            // Post-query JSON fallback sur ≤ N lignes — négligeable en temps
            $sirens = $rows->pluck('siren')->filter()->toArray();
            if (!empty($sirens)) {
                $fallback = DB::table('bodacc_scan')
                    ->whereIn('siren', $sirens)
                    ->whereIn('scan_year', $scanYears)
                    ->where('type_annonce', 'modification')
                    ->select([
                        'siren',
                        DB::raw("MAX(COALESCE(
                            NULLIF(TRIM(raison_sociale), ''),
                            NULLIF(JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.commercant')), ''),
                            JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.denomination'))
                        )) AS raison_sociale_full"),
                    ])
                    ->groupBy('siren')
                    ->get()
                    ->keyBy('siren');

                $rows = $rows->map(function ($row) use ($fallback) {
                    if (empty($row->raison_sociale) && isset($fallback[$row->siren])) {
                        $row->raison_sociale = $fallback[$row->siren]->raison_sociale_full;
                    }
                    return $row;
                });
            }

            $rows = $this->attachOpportunityData($rows);
            return $this->attachVendeurScoreData($rows);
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
    /**
     * Liste filtrée et paginée des vendeurs potentiels.
     *
     * Pattern identique à getAcquereurs() : agrégation SQL complète mise en cache,
     * filtres secondaires + tri + pagination appliqués en PHP.
     *
     * Pourquoi ce pattern :
     * - Le GROUP BY sur 177k lignes bodacc_scan prend 4-6s à froid (inévitable).
     * - leftJoinSub(company_valuations) ajoutait 2s supplémentaires → retiré, fait en post-query.
     * - count() sur une requête GROUP BY retournait toujours 1 (bug Laravel/MySQL GROUP BY aggr).
     * - Solution : cache 30min de la liste agrégée complète, pagination PHP instantanée.
     *
     * Filtres SQL (dans la clé de cache) : famille, departement, has_score, search.
     * Filtres PHP (après cache, pas dans la clé) : nb_signaux_min, age_min, age_max.
     * Tri et pagination : entièrement en PHP sur le tableau caché.
     */
    public function getVendeursPotentiels(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        $page    = max(1, (int) ($filters['page'] ?? 1));
        $sortBy  = in_array($filters['sort_by'] ?? '', ['raison_sociale', 'nb_signaux', 'dernier_signal', 'age_dirigeant', 'score', 'vendeur_score'])
            ? ($filters['sort_by'] ?? 'nb_signaux') : 'nb_signaux';
        $sortDir = ($filters['sort_dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        // Clé de cache sur les filtres SQL uniquement (pas page/sort/per_page/age/nb_signaux_min).
        $sqlFilters = [
            'famille'     => $filters['famille']     ?? '',
            'departement' => $filters['departement'] ?? '',
            'has_score'   => !empty($filters['has_score']),
            'search'      => $filters['search']      ?? '',
            'has_listing' => !empty($filters['has_listing']),
        ];
        $cacheKey = 'vendeur.potentiels.all.v5.' . md5(serialize($sqlFilters));

        // ── AGRÉGATION SQL (mise en cache 30 min) ────────────────────────────────
        // Colonnes exclues du cache pour limiter la mémoire (~222MB pour 177k rows) :
        //   – types_signaux (GROUP_CONCAT + JSON_EXTRACT bodacc_raw par ligne → +~300MB)
        //   – raison_sociale via JSON fallback (COALESCE JSON_EXTRACT → remplacé par MAX(raison_sociale))
        //   – valuation_median (leftJoinSub company_valuations ajoutait 2s)
        // Ces colonnes sont rechargées en post-query sur les 25 lignes de la page (≤ 5ms).
        // Cache file (pas database) — le blob sérialisé de 177k objets dépasse
        // max_allowed_packet MySQL (64MB). Le driver file n'a pas cette contrainte.
        // Limite mémoire élevée avant toute opération sur le cache :
        // – cache froid : buildVendeurAggregation() + sérialisation 177k objets ≈ 600MB
        // – cache chaud : désérialisation du blob fichier ≈ 300MB
        // Sans ce SET avant le remember(), un cache chaud dépassait la limite 512MB par défaut.
        $previousMemoryLimit = ini_get('memory_limit');
        ini_set('memory_limit', '1024M');

        try {
            $allRows = Cache::store('file')->remember($cacheKey, 1800, function () use ($sqlFilters) {
                return $this->buildVendeurAggregation($sqlFilters);
            });
        } finally {
            if ($previousMemoryLimit !== false) {
                ini_set('memory_limit', (string) $previousMemoryLimit);
            }
        }

        // ── FILTRES PHP (nb_signaux_min, age_min, age_max) ───────────────────────
        $filtered = $allRows;

        if (!empty($filters['nb_signaux_min'])) {
            $min = (int) $filters['nb_signaux_min'];
            $filtered = array_filter($filtered, fn ($r) => (int) $r->nb_signaux >= $min);
        }

        if (!empty($filters['age_min']) || !empty($filters['age_max'])) {
            $ageMin = !empty($filters['age_min']) ? (int) $filters['age_min'] : null;
            $ageMax = !empty($filters['age_max']) ? (int) $filters['age_max'] : null;
            $now    = now();

            $filtered = array_filter($filtered, function ($r) use ($ageMin, $ageMax, $now) {
                if (empty($r->date_naissance_dirigeant)) {
                    return false;
                }
                $birth = \DateTime::createFromFormat('Y-m', $r->date_naissance_dirigeant);
                if (!$birth) {
                    return false;
                }
                $age = (int) $birth->diff(new \DateTime($now->toDateString()))->y;
                if ($ageMin !== null && $age < $ageMin) {
                    return false;
                }
                if ($ageMax !== null && $age > $ageMax) {
                    return false;
                }
                return true;
            });
        }

        $filtered = array_values($filtered);
        $total    = count($filtered);

        // ── TRI PHP — array_multisort (2× plus rapide que usort sur 177k lignes) ──
        // Le cache est déjà trié nb_signaux DESC (pré-trié dans buildVendeurAggregation).
        // → Sort par défaut = 0ms (juste array_slice). Autres sorts : ~400ms.
        $isDefaultSort = $sortBy === 'nb_signaux' && $sortDir === 'desc';

        if (!$isDefaultSort) {
            $sortOrder = $sortDir === 'asc' ? SORT_ASC : SORT_DESC;

            switch ($sortBy) {
                case 'raison_sociale':
                    $keys = array_map(fn ($r) => $r->raison_sociale ?? "\xff", $filtered);
                    array_multisort($keys, $sortOrder, SORT_STRING | SORT_FLAG_CASE, $filtered);
                    break;

                case 'dernier_signal':
                    $keys = array_column($filtered, 'dernier_signal');
                    array_multisort($keys, $sortOrder, SORT_STRING, $filtered);
                    break;

                case 'age_dirigeant':
                    // DESC âge = plus âgé en premier = date naissance la plus ancienne (ASC date)
                    $keys = array_map(fn ($r) => $r->date_naissance_dirigeant ?? "\xff", $filtered);
                    $order = $sortDir === 'desc' ? SORT_ASC : SORT_DESC;
                    array_multisort($keys, $order, SORT_STRING, $filtered);
                    break;

                case 'score':
                    // null → -1 pour pousser les sans-score en fin
                    $keys  = array_map(fn ($r) => $r->opportunity_score ?? -1, $filtered);
                    $keys2 = array_column($filtered, 'nb_signaux');
                    array_multisort($keys, $sortOrder, SORT_NUMERIC, $keys2, SORT_DESC, SORT_NUMERIC, $filtered);
                    break;

                case 'vendeur_score':
                    $keys  = array_map(fn ($r) => $r->vendeur_score ?? -1, $filtered);
                    $keys2 = array_column($filtered, 'nb_signaux');
                    array_multisort($keys, $sortOrder, SORT_NUMERIC, $keys2, SORT_DESC, SORT_NUMERIC, $filtered);
                    break;

                default: // nb_signaux ASC
                    $keys  = array_column($filtered, 'nb_signaux');
                    $keys2 = array_column($filtered, 'dernier_signal');
                    array_multisort($keys, $sortOrder, SORT_NUMERIC, $keys2, SORT_DESC, SORT_STRING, $filtered);
                    break;
            }
        }

        // ── PAGINATION PHP ───────────────────────────────────────────────────────
        $offset   = ($page - 1) * $perPage;
        $pageRows = array_slice($filtered, $offset, $perPage);

        // ── POST-QUERY : données exclues du cache, chargées pour la page seule ────
        $pageSirens    = array_values(array_filter(array_column($pageRows, 'siren')));
        $pageCompanyIds = array_values(array_filter(array_column($pageRows, 'company_id')));

        // Valorisation (1 requête, ≤ 25 company_ids)
        $valuations = [];
        if (!empty($pageCompanyIds)) {
            $valuations = DB::table('company_valuations')
                ->whereIn('company_id', $pageCompanyIds)
                ->select(['company_id', DB::raw('MAX(valuation_median) AS valuation_median')])
                ->groupBy('company_id')
                ->get()
                ->keyBy('company_id')
                ->all();
        }

        // types_signaux + raison_sociale fallback JSON — 1 requête ciblée sur ≤ 25 SIRENs
        // GROUP_CONCAT uniquement ici (pas sur 177k lignes) : négligeable en temps.
        $signalDetails = [];
        if (!empty($pageSirens)) {
            if (DB::getDriverName() === 'mysql') {
                DB::statement('SET SESSION group_concat_max_len = 65536');
            }
            $scanYears = $this->getModificationScanYears();
            $details = DB::table('bodacc_scan AS m')
                ->whereIn('m.siren', $pageSirens)
                ->whereIn('m.scan_year', $scanYears)
                ->where('m.type_annonce', 'modification')
                ->where('m.date_publication', '>=', DB::raw('DATE_SUB(NOW(), INTERVAL 24 MONTH)'))
                ->select([
                    'm.siren',
                    DB::raw("MAX(COALESCE(
                        NULLIF(TRIM(m.raison_sociale), ''),
                        NULLIF(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.commercant')), ''),
                        JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.denomination'))
                    )) AS raison_sociale_full"),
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
                ])
                ->groupBy('m.siren')
                ->get()
                ->keyBy('siren')
                ->all();

            foreach ($details as $siren => $d) {
                $signalDetails[$siren] = [
                    'raison_sociale_full' => $d->raison_sociale_full,
                    'types_signaux'       => $d->types_signaux,
                ];
            }
        }

        // Fusionner les données post-query dans les lignes de la page
        foreach ($pageRows as &$row) {
            $row->valuation_median = isset($row->company_id) && isset($valuations[$row->company_id])
                ? (float) $valuations[$row->company_id]->valuation_median
                : null;

            $sd = $signalDetails[$row->siren] ?? null;
            $row->types_signaux = $sd['types_signaux'] ?? null;
            // Compléter raison_sociale si la colonne brute était vide
            if (empty($row->raison_sociale) && !empty($sd['raison_sociale_full'])) {
                $row->raison_sociale = $sd['raison_sociale_full'];
            }
        }
        unset($row);

        return new LengthAwarePaginator($pageRows, $total, $perPage, $page, [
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

        $allAggregated = Cache::store('file')->remember($cacheKey, 1800, function () use ($year, $famille, $cessionType) {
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

            // Pré-tri count DESC dans le cache — array_multisort (plus rapide que usort sur 37k lignes)
            $acquereurs = array_values($acquereurs);
            $countKeys = array_column($acquereurs, 'count');
            array_multisort($countKeys, SORT_DESC, SORT_NUMERIC, $acquereurs);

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

        // Tri dynamique — array_multisort sur clés pré-extraites (6× plus rapide que usort sur 37k lignes).
        // Le cache est pré-trié count DESC → tri par défaut = 0ms (direct array_slice).
        if ($sortBy === 'nom') {
            $keys = array_column($filtered, 'nom');
            array_multisort($keys, $sortDir === 'asc' ? SORT_ASC : SORT_DESC, SORT_STRING | SORT_FLAG_CASE, $filtered);
        } elseif ($sortBy === 'derniere_acquisition') {
            $keys = array_map(fn ($a) => $a['derniere_acquisition'] ?? '', $filtered);
            array_multisort($keys, $sortDir === 'asc' ? SORT_ASC : SORT_DESC, SORT_STRING, $filtered);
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
            ->leftJoin('vendeur_scores AS vs', 'vs.siren', '=', 'm.siren')
            ->leftJoinSub(
                DB::table('company_valuations')
                    ->select(['company_id', DB::raw('MAX(valuation_median) AS valuation_median')])
                    ->groupBy('company_id'),
                'cv',
                fn ($j) => $j->on('cv.company_id', '=', 'c.id')
            )
            ->leftJoinSub(
                DB::table('financial_data')
                    ->select(['company_id', DB::raw('MAX(fiscal_year) AS dernier_exercice')])
                    ->groupBy('company_id'),
                'fd',
                fn ($j) => $j->on('fd.company_id', '=', 'c.id')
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
                // Score vendeur
                DB::raw('MAX(vs.score) AS vendeur_score'),
                DB::raw('MAX(vs.level) AS vendeur_level'),
                DB::raw('MAX(vs.confidence) AS vendeur_confidence'),
                DB::raw('MAX(vs.details) AS vendeur_details'),
                DB::raw('MAX(vs.recommendation) AS vendeur_recommendation'),
                // Valorisation
                DB::raw('MAX(cv.valuation_median) AS valuation_median'),
                // Dernier exercice comptable
                DB::raw('MAX(fd.dernier_exercice) AS dernier_exercice'),
                // Date de création
                DB::raw('MAX(m.date_creation_entreprise) AS date_creation_entreprise'),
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
            return $this->buildFallbackDetail($siren);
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
            'vendeur_score'            => $first->vendeur_score !== null ? (int) $first->vendeur_score : null,
            'vendeur_level'            => $first->vendeur_level,
            'vendeur_confidence'       => $first->vendeur_confidence,
            'vendeur_details'          => $first->vendeur_details ? json_decode($first->vendeur_details, true) : null,
            'vendeur_recommendation'   => $first->vendeur_recommendation,
            'valuation_median'         => $first->valuation_median !== null ? (float) $first->valuation_median : null,
            'date_creation_entreprise' => $first->date_creation_entreprise,
            'dernier_exercice'         => $first->dernier_exercice !== null ? (int) $first->dernier_exercice : null,
            'signaux'                  => $signaux,
            'has_plan_cession'         => $this->checkHasPlanCession($first->company_id),
            'listing_detected'         => $this->getListingDetected($first->siren),
            'dissolution_detail'       => $this->getDissolutionDetail($first->siren),
            'financial_history'        => $this->getFinancialHistory($first->company_id !== null ? (int) $first->company_id : null),
            'ma_news_mentions'         => $this->getMaNewsMentions($first->siren),
        ];
    }

    /**
     * Fallback : construit une fiche détail pour un SIREN qui n'a pas d'entrée
     * `modification` dans `bodacc_scan` (ex : SIREN venant d'un plan de cession BODACC,
     * d'un listing JAL/Greffe/Transentreprise, ou d'un article de presse M&A).
     *
     * Cherche d'abord dans `bodacc_scan` (tout type), puis dans `companies` uniquement.
     * Retourne toujours une fiche : soit enrichie depuis les données trouvées, soit un stub
     * minimal si le SIREN est introuvable partout.
     */
    private function buildFallbackDetail(string $siren): array
    {
        // ── Étape 1 : chercher la ligne bodacc_scan la plus récente (tout type) ─────
        $bodacc = DB::table('bodacc_scan')
            ->where('siren', $siren)
            ->orderByDesc('date_publication')
            ->select([
                'siren', 'raison_sociale', 'code_naf',
                'date_naissance_dirigeant', 'nom_dirigeant', 'fonction_dirigeant',
                'code_postal', 'date_creation_entreprise', 'bodacc_raw',
            ])
            ->first();

        // ── Étape 2 : chercher les données enrichies dans `companies` ──────────────
        $company = DB::table('companies AS c')
            ->leftJoin('opportunity_scores AS os', 'os.company_id', '=', 'c.id')
            ->leftJoin('vendeur_scores AS vs', 'vs.siren', '=', 'c.siren')
            ->leftJoinSub(
                DB::table('company_valuations')
                    ->select(['company_id', DB::raw('MAX(valuation_median) AS valuation_median')])
                    ->groupBy('company_id'),
                'cv',
                fn ($j) => $j->on('cv.company_id', '=', 'c.id')
            )
            ->leftJoinSub(
                DB::table('financial_data')
                    ->select(['company_id', DB::raw('MAX(fiscal_year) AS dernier_exercice')])
                    ->groupBy('company_id'),
                'fd',
                fn ($j) => $j->on('fd.company_id', '=', 'c.id')
            )
            ->select([
                'c.id AS company_id',
                DB::raw('c.name AS company_name'),
                DB::raw('c.naf_code AS company_naf_code'),
                'c.postal_code',
                'c.capital',
                DB::raw('COALESCE(c.legal_form, c.forme_juridique_inpi) AS forme_juridique'),
                'c.health_status',
                'c.effectifs',
                'c.inpi_enriched_at',
                'c.city',
                DB::raw('MAX(os.score) AS opportunity_score'),
                DB::raw('MAX(os.level) AS opportunity_level'),
                DB::raw('MAX(vs.score) AS vendeur_score'),
                DB::raw('MAX(vs.level) AS vendeur_level'),
                DB::raw('MAX(vs.confidence) AS vendeur_confidence'),
                DB::raw('MAX(vs.details) AS vendeur_details'),
                DB::raw('MAX(vs.recommendation) AS vendeur_recommendation'),
                DB::raw('MAX(cv.valuation_median) AS valuation_median'),
                DB::raw('MAX(fd.dernier_exercice) AS dernier_exercice'),
            ])
            ->where('c.siren', $siren)
            ->whereNull('c.deleted_at')
            ->groupBy([
                'c.id', 'c.name', 'c.naf_code', 'c.postal_code', 'c.capital',
                'c.legal_form', 'c.forme_juridique_inpi', 'c.health_status',
                'c.effectifs', 'c.inpi_enriched_at', 'c.city',
            ])
            ->first();

        // Ni dans bodacc_scan ni dans companies → stub minimal avec juste le SIREN
        // (les boutons Annuaire/INPI créeront la company automatiquement)
        if (! $bodacc && ! $company) {
            return [
                'siren'                    => $siren,
                'raison_sociale'           => null,
                'code_naf'                 => null,
                'health_status'            => null,
                'effectifs'                => null,
                'code_postal'              => null,
                'nom_dirigeant'            => null,
                'fonction_dirigeant'       => null,
                'date_naissance_dirigeant' => null,
                'capital_social'           => null,
                'forme_juridique'          => null,
                'inpi_enriched_at'         => null,
                'annuaire_enriched'        => false,
                'company_id'               => null,
                'opportunity_score'        => null,
                'opportunity_level'        => null,
                'vendeur_score'            => null,
                'vendeur_level'            => null,
                'vendeur_confidence'       => null,
                'vendeur_details'          => null,
                'vendeur_recommendation'   => null,
                'valuation_median'         => null,
                'date_creation_entreprise' => null,
                'dernier_exercice'         => null,
                'signaux'                  => [],
                'has_plan_cession'         => false,
                // Intentionnel : un listing actif peut déjà exister pour ce SIREN
                // même si aucune ligne bodacc_scan/company n'a encore été créée.
                'listing_detected'         => $this->getListingDetected($siren),
                'dissolution_detail'       => null,
                'financial_history'        => [],
                'ma_news_mentions'         => $this->getMaNewsMentions($siren),
            ];
        }

        // Fusion : bodacc_scan prioritaire pour identité légale brute ;
        // companies prioritaire pour enrichissements (city, capital, dirigeant INPI…)
        $raisonSociale = null;
        if ($bodacc) {
            $raw = is_string($bodacc->bodacc_raw) ? json_decode($bodacc->bodacc_raw, true) : null;
            $raisonSociale = trim($bodacc->raison_sociale ?? '')
                ?: ($raw['fields']['commercant'] ?? null)
                ?: ($raw['fields']['denomination'] ?? null);
        }
        $raisonSociale = $raisonSociale ?: ($company?->company_name ?? null);

        $companyId = $company ? (int) $company->company_id : null;

        return [
            'siren'                    => $siren,
            'raison_sociale'           => $raisonSociale ?: null,
            'code_naf'                 => $bodacc?->code_naf ?? $company?->company_naf_code ?? null,
            'health_status'            => $company?->health_status ?? null,
            'effectifs'                => $company?->effectifs !== null ? (int) $company->effectifs : null,
            'code_postal'              => $bodacc?->code_postal ?? $company?->postal_code ?? null,
            'nom_dirigeant'            => $bodacc?->nom_dirigeant ?? null,
            'fonction_dirigeant'       => $bodacc?->fonction_dirigeant ?? null,
            'date_naissance_dirigeant' => $bodacc?->date_naissance_dirigeant ?? null,
            'capital_social'           => $company?->capital !== null ? (int) $company->capital : null,
            'forme_juridique'          => $company?->forme_juridique ?? null,
            'inpi_enriched_at'         => $company?->inpi_enriched_at ?? null,
            'annuaire_enriched'        => ! empty($company?->city),
            'company_id'               => $companyId,
            'opportunity_score'        => $company?->opportunity_score !== null ? (int) $company->opportunity_score : null,
            'opportunity_level'        => $company?->opportunity_level ?? null,
            'vendeur_score'            => $company?->vendeur_score !== null ? (int) $company->vendeur_score : null,
            'vendeur_level'            => $company?->vendeur_level ?? null,
            'vendeur_confidence'       => $company?->vendeur_confidence ?? null,
            'vendeur_details'          => $company?->vendeur_details ? json_decode($company->vendeur_details, true) : null,
            'vendeur_recommendation'   => $company?->vendeur_recommendation ?? null,
            'valuation_median'         => $company?->valuation_median !== null ? (float) $company->valuation_median : null,
            'date_creation_entreprise' => $bodacc?->date_creation_entreprise ?? null,
            'dernier_exercice'         => $company?->dernier_exercice !== null ? (int) $company->dernier_exercice : null,
            'signaux'                  => [],   // pas de signaux modification pour ce SIREN
            'has_plan_cession'         => $this->checkHasPlanCession($companyId),
            'listing_detected'         => $this->getListingDetected($siren),
            'dissolution_detail'       => null,
            'financial_history'        => $this->getFinancialHistory($companyId),
            'ma_news_mentions'         => $this->getMaNewsMentions($siren),
        ];
    }

    private function checkHasPlanCession(mixed $companyId): bool
    {
        if ($companyId === null) {
            return false;
        }
        return DB::table('bodacc_announcements')
            ->where('company_id', (int) $companyId)
            ->where('content', 'LIKE', '%plan de cession%')
            ->exists();
    }

    /**
     * Retourne les informations de la meilleure annonce active dans `listings` pour ce SIREN.
     * Priorise les sources officielles (greffe, jal) avec la confiance la plus haute.
     *
     * @return array{source: string, titre: string, date_publication: ?string, prix_demande: ?float, siren_confidence: int, url: ?string}|null
     */
    private function getListingDetected(string $siren): ?array
    {
        $listing = DB::table('listings')
            ->where('siren', $siren)
            ->where('is_active', true)
            ->orderByRaw("
                CASE
                    WHEN source = 'greffe' THEN 2
                    WHEN source = 'jal' THEN 1
                    ELSE 0
                END DESC
            ")
            ->orderByDesc('siren_confidence')
            ->select(['source', 'titre', 'date_publication', 'prix_demande', 'siren_confidence', 'url'])
            ->first();

        if (! $listing) {
            return null;
        }

        return [
            'source'           => $listing->source,
            'titre'            => $listing->titre,
            'date_publication' => $listing->date_publication,
            'prix_demande'     => $listing->prix_demande !== null ? (float) $listing->prix_demande : null,
            'siren_confidence' => (int) $listing->siren_confidence,
            'url'              => $listing->url,
        ];
    }

    /**
     * Retourne le détail de la dissolution amiable la plus récente (36 mois),
     * ou null si aucune n'est détectée.
     *
     * @return array{date_publication: string, descriptif: string|null}|null
     */
    private function getDissolutionDetail(string $siren): ?array
    {
        $record = DB::table('bodacc_scan')
            ->where('siren', $siren)
            ->where('type_annonce', 'modification')
            ->where('date_publication', '>=', now()->subMonths(36)->format('Y-m-d'))
            ->where(function ($q) {
                $q->where('bodacc_raw', 'LIKE', '%dissolution%')
                  ->orWhere('bodacc_raw', 'LIKE', '%liquidation amiable%');
            })
            ->orderByDesc('date_publication')
            ->select(['date_publication', 'bodacc_raw'])
            ->first();

        if (! $record) {
            return null;
        }

        // Extraire le descriptif depuis bodacc_raw JSON
        // bodacc_raw.fields.modificationsgenerales peut être :
        //   - une string JSON imbriquée : '{"descriptif": "Dissolution de la société."}'
        //   - une string plain : "dissolution de la société"
        $raw        = is_string($record->bodacc_raw) ? json_decode($record->bodacc_raw, true) : null;
        $descriptif = null;
        if (is_array($raw)) {
            $modif = $raw['fields']['modificationsgenerales'] ?? null;
            if (is_string($modif)) {
                // Tenter un second décodage JSON (format imbriqué)
                $inner = json_decode($modif, true);
                if (is_array($inner) && isset($inner['descriptif'])) {
                    $descriptif = trim((string) $inner['descriptif']);
                } else {
                    $descriptif = trim($modif);
                }
            }
        }

        return [
            'date_publication' => $record->date_publication,
            'descriptif'       => $descriptif ?: null,
        ];
    }

    /**
     * Retourne l'historique financier d'une entreprise (3 derniers exercices max).
     * Retourne un tableau vide si pas de company_id ou pas de données.
     *
     * @return list<array{fiscal_year: int, revenue: float|null, profit: float|null, source: string}>
     */
    private function getFinancialHistory(?int $companyId): array
    {
        if ($companyId === null) {
            return [];
        }

        return DB::table('financial_data')
            ->where('company_id', $companyId)
            ->orderByDesc('fiscal_year')
            ->limit(3)
            ->select(['fiscal_year', 'revenue', 'profit', 'source'])
            ->get()
            ->map(fn ($row) => [
                'fiscal_year' => (int) $row->fiscal_year,
                'revenue'     => $row->revenue !== null ? (float) $row->revenue : null,
                'profit'      => $row->profit  !== null ? (float) $row->profit  : null,
                'source'      => $row->source  ?? 'inpi',
            ])
            ->values()
            ->all();
    }

    /**
     * Retourne les mentions presse M&A pour un SIREN (max 5, pertinentes, triées par date desc).
     *
     * Utilisé par `getVendeurDetail()` pour alimenter la card "Couverture presse M&A".
     *
     * @return list<array{id: int, source: string, titre: string, url: string, date_publication: string, type_operation: string|null, montant_euros: int|null, acheteur: string|null, secteur: string|null, is_pme: bool|null}>
     */
    private function getMaNewsMentions(string $siren): array
    {
        return DB::table('ma_news')
            ->where('siren', $siren)
            ->where('is_relevant', true)
            ->orderByDesc('date_publication')
            ->limit(5)
            ->get(['id', 'source', 'titre', 'url', 'date_publication',
                   'type_operation', 'montant_euros', 'acheteur', 'secteur', 'is_pme'])
            ->map(fn ($r) => (array) $r)
            ->all();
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
    // Recherche rapide (widget dashboard)
    // =========================================================================

    /**
     * Recherche textuelle dans les vendeurs potentiels — par SIREN (préfixe) ou raison_sociale.
     *
     * Stratégie cache-first :
     * 1. Si le cache de la liste complète (sans filtres) est chaud → filtrage PHP en mémoire (<5ms).
     * 2. Si cache froid → requête SQL simplifiée sans exclusion cession (GROUP BY seul, pas de JOIN).
     *    L'approximation est acceptable pour de l'autocomplétion.
     */
    public function searchVendeurs(string $q, int $limit = 8): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return [];
        }

        $isSiren  = (bool) preg_match('/^\d+$/', $q);
        $qLower   = mb_strtolower($q);

        // ── Stratégie 1 : cache chaud — filtrage PHP sur la liste pré-agrégée ──────
        $defaultCacheKey = 'vendeur.potentiels.all.v4.' . md5(serialize([
            'famille' => '', 'departement' => '', 'has_score' => false, 'search' => '',
        ]));

        $allRows = Cache::store('file')->get($defaultCacheKey);

        if ($allRows !== null) {
            $results = [];
            foreach ($allRows as $row) {
                if ($isSiren) {
                    $match = str_starts_with($row->siren ?? '', $q);
                } else {
                    $match = str_contains(mb_strtolower($row->raison_sociale ?? ''), $qLower);
                }
                if ($match) {
                    $results[] = [
                        'siren'          => $row->siren,
                        'raison_sociale' => $row->raison_sociale,
                        'code_naf'       => $row->code_naf,
                        'nb_signaux'     => (int) $row->nb_signaux,
                    ];
                    if (count($results) >= $limit) {
                        break; // le cache est pré-trié nb_signaux DESC — on s'arrête dès la limite
                    }
                }
            }
            return $results;
        }

        // ── Stratégie 2 : cache froid — SQL simplifié (sans JOIN cession) ──────────
        $search    = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
        $scanYears = $this->getModificationScanYears();

        $rows = DB::table('bodacc_scan')
            ->select([
                'siren',
                DB::raw("NULLIF(MAX(NULLIF(TRIM(raison_sociale), '')), '') AS raison_sociale"),
                DB::raw('MAX(code_naf) AS code_naf'),
                DB::raw('COUNT(DISTINCT id) AS nb_signaux'),
            ])
            ->whereIn('scan_year', $scanYears)
            ->where('type_annonce', 'modification')
            ->where('date_publication', '>=', DB::raw('DATE_SUB(NOW(), INTERVAL 24 MONTH)'))
            ->whereNotNull('siren')
            ->where('siren', '!=', '')
            ->where(function ($qb) use ($search, $isSiren) {
                if ($isSiren) {
                    $qb->where('siren', 'LIKE', "{$search}%");
                } else {
                    $qb->where('raison_sociale', 'LIKE', "%{$search}%");
                }
            })
            ->groupBy('siren')
            ->orderByDesc(DB::raw('COUNT(DISTINCT id)'))
            ->limit($limit)
            ->get();

        return $rows->map(fn ($r) => [
            'siren'          => $r->siren,
            'raison_sociale' => $r->raison_sociale,
            'code_naf'       => $r->code_naf,
            'nb_signaux'     => (int) $r->nb_signaux,
        ])->all();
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
    // =========================================================================
    // Méthodes Analyse
    // =========================================================================

    /**
     * Agrégats pour la page Analyse — distribution scores, score moyen par famille,
     * répartition âge dirigeants, top départements très probables.
     * Tout en cache 30 min — indépendant des paramètres utilisateur.
     */
    /**
     * Agrégats de la page Analyse — filtrables par famille NAF.
     * Cache par famille (clé v2) : 30 min.
     */
    public function getAnalyseAggregates(string $famille = ''): array
    {
        $cacheKey = 'vendeur.analyse.v3.' . md5($famille);
        return Cache::remember($cacheKey, 1800, function () use ($famille) {
            $scanYears    = $this->getModificationScanYears();
            $scanYearsStr = implode(',', $scanYears);
            $driver       = DB::getDriverName();
            $familleSql   = $this->familleSql;
            $familleCond  = $famille !== '' ? "AND ({$familleSql}) = ?" : '';
            $bind         = $famille !== '' ? [$famille] : [];

            // 1. Distribution des 4 niveaux + confiance (vendeur_scores seule — table légère)
            $distRows = DB::select("
                SELECT
                    SUM(CASE WHEN level = 'tres_probable' THEN 1 ELSE 0 END) AS tres_probable,
                    SUM(CASE WHEN level = 'probable' THEN 1 ELSE 0 END)      AS probable,
                    SUM(CASE WHEN level = 'possible' THEN 1 ELSE 0 END)      AS possible,
                    SUM(CASE WHEN level = 'faible' THEN 1 ELSE 0 END)        AS faible,
                    COUNT(*)                     AS total,
                    ROUND(AVG(score), 1)         AS avg_score,
                    SUM(CASE WHEN confidence = 'high' THEN 1 ELSE 0 END)     AS high_conf,
                    SUM(CASE WHEN confidence = 'medium' THEN 1 ELSE 0 END)   AS medium_conf,
                    SUM(CASE WHEN confidence = 'low' THEN 1 ELSE 0 END)      AS low_conf
                FROM vendeur_scores
            ");
            $dist = $distRows[0] ?? null;
            $distTotal = (int) ($dist->total ?? 0);

            $distribution = [
                ['level' => 'tres_probable', 'label' => 'Très probable', 'count' => (int) ($dist->tres_probable ?? 0), 'pct' => $distTotal > 0 ? round(($dist->tres_probable / $distTotal) * 100, 1) : 0],
                ['level' => 'probable',      'label' => 'Probable',      'count' => (int) ($dist->probable      ?? 0), 'pct' => $distTotal > 0 ? round(($dist->probable      / $distTotal) * 100, 1) : 0],
                ['level' => 'possible',      'label' => 'Possible',      'count' => (int) ($dist->possible      ?? 0), 'pct' => $distTotal > 0 ? round(($dist->possible      / $distTotal) * 100, 1) : 0],
                ['level' => 'faible',        'label' => 'Faible',        'count' => (int) ($dist->faible        ?? 0), 'pct' => $distTotal > 0 ? round(($dist->faible        / $distTotal) * 100, 1) : 0],
            ];

            // 2. Score moyen par famille NAF
            $scoreByFamille = DB::select("
                SELECT famille, ROUND(AVG(vs_score), 1) AS avg_score, COUNT(*) AS count
                FROM (
                    SELECT m.siren, {$familleSql} AS famille, MAX(vs.score) AS vs_score
                    FROM bodacc_scan AS m
                    INNER JOIN vendeur_scores vs ON vs.siren = m.siren
                    WHERE m.type_annonce = 'modification'
                      AND m.scan_year IN ({$scanYearsStr})
                      {$familleCond}
                    GROUP BY m.siren, famille
                ) base
                WHERE famille != 'Autres / Non classé'
                GROUP BY famille
                ORDER BY avg_score DESC
            ", $bind);

            // 3. Répartition âge des dirigeants (scorés uniquement, par décennie)
            if ($driver === 'mysql') {
                $ageRows = DB::select("
                    SELECT
                        FLOOR(TIMESTAMPDIFF(YEAR, STR_TO_DATE(CONCAT(m.date_naissance_dirigeant, '-01'), '%Y-%m-%d'), NOW()) / 10) * 10 AS tranche,
                        COUNT(DISTINCT m.siren) AS count
                    FROM bodacc_scan AS m
                    INNER JOIN vendeur_scores vs ON vs.siren = m.siren
                    WHERE m.type_annonce = 'modification'
                      AND m.scan_year IN ({$scanYearsStr})
                      AND m.date_naissance_dirigeant IS NOT NULL
                      AND m.date_naissance_dirigeant REGEXP '^[0-9]{4}-[0-9]{2}$'
                    GROUP BY tranche
                    HAVING tranche BETWEEN 20 AND 90
                    ORDER BY tranche ASC
                ");
            } else {
                $ageBaseRows = DB::table('bodacc_scan AS m')
                    ->join('vendeur_scores AS vs', 'vs.siren', '=', 'm.siren')
                    ->where('m.type_annonce', 'modification')
                    ->whereIn('m.scan_year', $scanYears)
                    ->whereNotNull('m.date_naissance_dirigeant')
                    ->select(['m.siren', DB::raw('MAX(m.date_naissance_dirigeant) AS date_naissance_dirigeant')])
                    ->groupBy('m.siren')
                    ->get();

                $ageBuckets = [];
                $currentYear = (int) now()->format('Y');

                foreach ($ageBaseRows as $row) {
                    $birth = (string) ($row->date_naissance_dirigeant ?? '');
                    if (! preg_match('/^\d{4}-\d{2}$/', $birth)) {
                        continue;
                    }

                    $year = (int) substr($birth, 0, 4);
                    if ($year <= 0 || $year > $currentYear) {
                        continue;
                    }

                    $age = $currentYear - $year;
                    $tranche = (int) (floor($age / 10) * 10);
                    if ($tranche < 20 || $tranche > 90) {
                        continue;
                    }

                    $ageBuckets[$tranche] = ($ageBuckets[$tranche] ?? 0) + 1;
                }

                ksort($ageBuckets);
                $ageRows = [];
                foreach ($ageBuckets as $tranche => $count) {
                    $ageRows[] = (object) ['tranche' => $tranche, 'count' => $count];
                }
            }

            // 4. Top 10 départements très probables
            $deptRows = DB::select("
                SELECT
                    IF(LEFT(m.code_postal, 2) IN ('97', '98'), LEFT(m.code_postal, 3), LEFT(m.code_postal, 2)) AS dept,
                    COUNT(DISTINCT m.siren) AS count
                FROM bodacc_scan AS m
                INNER JOIN vendeur_scores vs ON vs.siren = m.siren AND vs.level = 'tres_probable'
                WHERE m.type_annonce = 'modification'
                  AND m.scan_year IN ({$scanYearsStr})
                  AND m.code_postal IS NOT NULL AND m.code_postal != ''
                  {$familleCond}
                GROUP BY dept
                ORDER BY count DESC
                LIMIT 10
            ", $bind);

            // 5. Total vendeurs potentiels — pour le taux de couverture
            // Utilise la même fenêtre 24 mois + exclusion cédants que getVendeurGeographicData
            $tvRow = DB::selectOne("
                SELECT COUNT(DISTINCT m.siren) AS cnt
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
                  {$familleCond}
            ", $bind);

            // 6. Types de signaux (direction, capital, siège) + dissolution amiable sur les scorés
            // INNER JOIN vendeur_scores réduit considérablement le scan vs getStats() global
            // en_dissolution ajouté dans le même SELECT — même JSON_EXTRACT, 0 surcoût
            $sigRow = DB::selectOne("
                SELECT
                    COUNT(DISTINCT CASE
                        WHEN lower_modif LIKE '%dirigeant%' OR lower_modif LIKE '%administrat%' OR lower_modif LIKE '%gérant%'
                        THEN siren END) AS direction,
                    COUNT(DISTINCT CASE WHEN lower_modif LIKE '%capital%'                          THEN siren END) AS capital,
                    COUNT(DISTINCT CASE WHEN lower_modif LIKE '%siège%' OR lower_modif LIKE '%siege%' THEN siren END) AS siege,
                    COUNT(DISTINCT CASE
                        WHEN lower_modif LIKE '%dissolution%' OR lower_modif LIKE '%liquidation amiable%'
                        THEN siren END) AS en_dissolution
                FROM (
                    SELECT m.siren,
                           LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.modificationsgenerales')), '')) AS lower_modif
                    FROM bodacc_scan AS m
                    INNER JOIN vendeur_scores vs ON vs.siren = m.siren
                    WHERE m.type_annonce = 'modification'
                      AND m.scan_year IN ({$scanYearsStr})
                      {$familleCond}
                ) base
            ", $bind);

            // 7. Vendeurs avec annonce de cession officielle confirmée (JAL ou Greffe)
            // Listings = 333 lignes max — requête triviale, filtrable par famille
            $listingRow = DB::selectOne("
                SELECT COUNT(DISTINCT m.siren) AS cnt
                FROM bodacc_scan AS m
                INNER JOIN listings l
                    ON l.siren = m.siren
                   AND l.is_active = 1
                   AND l.source IN ('jal', 'greffe')
                INNER JOIN vendeur_scores vs ON vs.siren = m.siren
                WHERE m.type_annonce = 'modification'
                  AND m.scan_year IN ({$scanYearsStr})
                  {$familleCond}
            ", $bind);

            return [
                'distribution'     => $distribution,
                'score_by_famille' => array_map(fn ($r) => [
                    'famille'   => $r->famille,
                    'avg_score' => (float) $r->avg_score,
                    'count'     => (int) $r->count,
                ], $scoreByFamille),
                'age_dirigeant'    => array_map(fn ($r) => [
                    'tranche' => (int) $r->tranche,
                    'label'   => $r->tranche . '–' . ($r->tranche + 9) . ' ans',
                    'count'   => (int) $r->count,
                ], $ageRows),
                'top_departements' => array_map(fn ($r) => [
                    'dept'  => $r->dept,
                    'count' => (int) $r->count,
                ], $deptRows),
                'total_scores'     => $distTotal,
                'total_vendeurs'   => (int) ($tvRow->cnt ?? 0),
                'avg_score'        => (float) ($dist->avg_score ?? 0),
                'confidence'       => [
                    'high'   => (int) ($dist->high_conf   ?? 0),
                    'medium' => (int) ($dist->medium_conf ?? 0),
                    'low'    => (int) ($dist->low_conf    ?? 0),
                ],
                'signal_types'            => [
                    'direction' => (int) ($sigRow->direction ?? 0),
                    'capital'   => (int) ($sigRow->capital   ?? 0),
                    'siege'     => (int) ($sigRow->siege     ?? 0),
                ],
                'avec_annonce_officielle' => (int) ($listingRow->cnt      ?? 0),
                'en_dissolution'          => (int) ($sigRow->en_dissolution ?? 0),
            ];
        });
    }

    /**
     * Évolution mensuelle des signaux BODACC sur N mois — filtrables par famille.
     * Mis en cache 30 min par combinaison (months, famille).
     */
    public function getSignauxMensuel(int $months = 12, string $famille = ''): array
    {
        $cacheKey = 'vendeur.signaux_mensuel.v1.' . $months . '.' . md5($famille);

        return Cache::remember($cacheKey, 1800, function () use ($months, $famille) {
            $scanYears = $this->getModificationScanYears();
            $startDate = now()->subMonths($months)->startOfMonth()->toDateString();
            $driver    = DB::getDriverName();

            $monthExpr = match ($driver) {
                'mysql'  => "DATE_FORMAT(date_publication, '%Y-%m')",
                'sqlite' => "strftime('%Y-%m', date_publication)",
                'pgsql'  => "TO_CHAR(date_publication, 'YYYY-MM')",
                default  => null,
            };

            if ($monthExpr === null) {
                $rawRows = DB::table('bodacc_scan')
                    ->where('type_annonce', 'modification')
                    ->whereIn('scan_year', $scanYears)
                    ->whereDate('date_publication', '>=', $startDate)
                    ->when($famille !== '', fn ($q) => $q->whereRaw("({$this->familleSql}) = ?", [$famille]))
                    ->select(['date_publication'])
                    ->get();

                $grouped = [];
                foreach ($rawRows as $row) {
                    $month = substr((string) $row->date_publication, 0, 7);
                    if (! preg_match('/^\d{4}-\d{2}$/', $month)) {
                        continue;
                    }
                    $grouped[$month] = ($grouped[$month] ?? 0) + 1;
                }
                ksort($grouped);

                return array_map(
                    fn ($month, $count) => ['month' => $month, 'count' => $count],
                    array_keys($grouped),
                    array_values($grouped)
                );
            }

            $query = DB::table('bodacc_scan')
                ->selectRaw("{$monthExpr} AS month, COUNT(*) AS count")
                ->where('type_annonce', 'modification')
                ->whereIn('scan_year', $scanYears)
                ->whereDate('date_publication', '>=', $startDate)
                ->when($famille !== '', fn ($q) => $q->whereRaw("({$this->familleSql}) = ?", [$famille]))
                ->groupBy('month')
                ->orderBy('month');

            return $query->get()
                ->map(fn ($r) => ['month' => $r->month, 'count' => (int) $r->count])
                ->all();
        });
    }

    /**
     * Statistiques agrégées sur la table listings (annonces de cession officielles).
     * Pas de filtre famille — listings n'a pas de code NAF mappé aux familles.
     * Cache 1h (données quotidiennes — cron listings:scrape à 07h00).
     */
    public function getListingsStats(): array
    {
        return Cache::remember('vendeur.listings_stats.v1', 3600, function () {
            // Agrégat sources + SIREN résolus en une passe (Pattern 6)
            $row = DB::selectOne("
                SELECT
                    COUNT(*)                                                           AS total,
                    SUM(CASE WHEN source = 'jal'             THEN 1 ELSE 0 END)       AS jal_total,
                    SUM(CASE WHEN source = 'greffe'          THEN 1 ELSE 0 END)       AS greffe_total,
                    SUM(CASE WHEN source = 'transentreprise' THEN 1 ELSE 0 END)       AS transentreprise_total,
                    SUM(CASE WHEN siren IS NOT NULL          THEN 1 ELSE 0 END)       AS siren_resolved
                FROM listings
                WHERE is_active = 1
            ");

            // Top 5 départements (colonne `departement` déjà extraite à l'import)
            $deptRows = DB::select("
                SELECT departement AS dept, COUNT(*) AS count
                FROM listings
                WHERE is_active = 1
                  AND departement IS NOT NULL AND departement != ''
                GROUP BY departement
                ORDER BY count DESC
                LIMIT 5
            ");

            return [
                'total'                => (int) ($row->total                ?? 0),
                'jal_total'            => (int) ($row->jal_total            ?? 0),
                'greffe_total'         => (int) ($row->greffe_total         ?? 0),
                'transentreprise_total'=> (int) ($row->transentreprise_total ?? 0),
                'siren_resolved'       => (int) ($row->siren_resolved       ?? 0),
                'top_depts'            => array_map(fn ($r) => [
                    'dept'  => $r->dept,
                    'count' => (int) $r->count,
                ], $deptRows),
            ];
        });
    }

    /**
     * Items individuels pour la vue carte des annonces légales.
     *
     * Retourne tous les listings actifs avec les champs nécessaires aux popups carte :
     * titre, source, commune, département, siren (pour lien fiche vendeur), url (fallback).
     * Cache 3600s — données journalières.
     */
    public function getListingsMapItems(): array
    {
        return Cache::remember('vendeur.listings_map_items.v1', 3600, function () {
            $rows = DB::select("
                SELECT
                    l.id,
                    l.siren,
                    l.titre,
                    l.source,
                    l.commune,
                    CASE
                        WHEN SUBSTR(l.departement, 1, 2) IN ('97', '98') THEN SUBSTR(l.departement, 1, 3)
                        ELSE SUBSTR(l.departement, 1, 2)
                    END AS departement,
                    l.url
                FROM listings l
                WHERE l.is_active = 1
                ORDER BY l.date_publication DESC
            ");

            return array_map(fn ($r) => [
                'id'          => (int) $r->id,
                'siren'       => $r->siren,
                'titre'       => $r->titre,
                'source'      => $r->source,
                'commune'     => $r->commune,
                'departement' => $r->departement,
                'url'         => $r->url,
            ], $rows);
        });
    }

    /**
     * Données cartographiques des annonces légales — agrégats par département.
     *
     * Utilisé par la vue carte de la page Annonces (onglet Annonces légales).
     * Pas de filtre famille — les listings n'ont pas de code NAF structuré.
     */
    public function getListingsMapData(): array
    {
        return Cache::remember('vendeur.listings_map.v1', 3600, function () {
            $rows = DB::select("
                SELECT
                    CASE
                        WHEN SUBSTR(departement, 1, 2) IN ('97', '98') THEN SUBSTR(departement, 1, 3)
                        ELSE SUBSTR(departement, 1, 2)
                    END AS dept,
                    COUNT(*)                                                           AS total,
                    SUM(CASE WHEN source = 'jal'             THEN 1 ELSE 0 END)       AS jal,
                    SUM(CASE WHEN source = 'greffe'          THEN 1 ELSE 0 END)       AS greffe,
                    SUM(CASE WHEN source = 'transentreprise' THEN 1 ELSE 0 END)       AS transentreprise
                FROM listings
                WHERE is_active = 1
                  AND departement IS NOT NULL
                  AND departement != ''
                GROUP BY
                    CASE
                        WHEN SUBSTR(departement, 1, 2) IN ('97', '98') THEN SUBSTR(departement, 1, 3)
                        ELSE SUBSTR(departement, 1, 2)
                    END
                ORDER BY total DESC
            ");

            return array_map(fn ($r) => [
                'dept'             => $r->dept,
                'total'            => (int) $r->total,
                'jal'              => (int) $r->jal,
                'greffe'           => (int) $r->greffe,
                'transentreprise'  => (int) $r->transentreprise,
            ], $rows);
        });
    }

    // =========================================================================
    // Helpers privés

    /**
     * Agrégation SQL complète des vendeurs potentiels — sans GROUP_CONCAT ni JSON fallback.
     * Appelé uniquement depuis la closure Cache::remember de getVendeursPotentiels().
     * La raison_sociale utilise MAX(m.raison_sociale) seulement ; le fallback JSON et
     * les types_signaux sont chargés en post-query sur les 25 lignes de la page.
     */
    private function buildVendeurAggregation(array $sqlFilters): array
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('SET SESSION sort_buffer_size = 33554432');
        }

        $scanYears  = $this->getModificationScanYears();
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
            ->leftJoin('opportunity_scores AS os', 'os.company_id', '=', 'c.id')
            ->leftJoin('vendeur_scores AS vs', 'vs.siren', '=', 'm.siren')
            ->leftJoinSub($cessionSub, 'cessed', fn ($j) => $j->on('cessed.cs', '=', 'm.siren'))
            ->select([
                'm.siren',
                DB::raw("NULLIF(MAX(NULLIF(TRIM(m.raison_sociale), '')), '') AS raison_sociale"),
                DB::raw('MAX(m.code_naf) AS code_naf'),
                DB::raw('MAX(m.date_naissance_dirigeant) AS date_naissance_dirigeant'),
                DB::raw('MAX(m.nom_dirigeant) AS nom_dirigeant'),
                DB::raw('MAX(m.fonction_dirigeant) AS fonction_dirigeant'),
                DB::raw('LEFT(MAX(m.code_postal), 2) AS code_postal'),
                DB::raw('COUNT(DISTINCT m.id) AS nb_signaux'),
                DB::raw('MAX(m.date_publication) AS dernier_signal'),
                DB::raw('MAX(c.id) AS company_id'),
                DB::raw('MAX(c.health_status) AS health_status'),
                DB::raw('MAX(c.effectifs) AS effectifs'),
                DB::raw('MAX(os.score) AS opportunity_score'),
                DB::raw('MAX(os.level) AS opportunity_level'),
                DB::raw('MAX(vs.score) AS vendeur_score'),
                DB::raw('MAX(vs.level) AS vendeur_level'),
                DB::raw('MAX(vs.confidence) AS vendeur_confidence'),
                DB::raw('EXISTS (SELECT 1 FROM listings l WHERE l.siren = m.siren AND l.is_active = 1) AS has_active_listing'),
            ])
            ->whereIn('m.scan_year', $scanYears)
            ->where('m.type_annonce', 'modification')
            ->where('m.date_publication', '>=', DB::raw('DATE_SUB(NOW(), INTERVAL 24 MONTH)'))
            ->whereNotNull('m.siren')
            ->where('m.siren', '!=', '')
            ->whereNull('cessed.cs');

        if (!empty($sqlFilters['famille'])) {
            $query->whereRaw($this->familleSql . ' = ?', [$sqlFilters['famille']]);
        }
        if (!empty($sqlFilters['departement'])) {
            $query->where('m.code_postal', 'LIKE', substr($sqlFilters['departement'], 0, 2) . '%');
        }
        if (!empty($sqlFilters['search'])) {
            $search = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($sqlFilters['search']));
            $query->where(function ($q) use ($search) {
                $q->where('m.raison_sociale', 'LIKE', "%{$search}%")
                  ->orWhere('m.siren', 'LIKE', "%{$search}%");
            });
        }
        if (!empty($sqlFilters['has_score'])) {
            $query->whereNotNull('os.score');
        }
        if (!empty($sqlFilters['has_listing'])) {
            $query->whereExists(function ($q) {
                $q->from('listings AS l_filter')
                  ->whereColumn('l_filter.siren', 'm.siren')
                  ->where('l_filter.is_active', 1);
            });
        }

        $rows = $query->groupBy('m.siren')->get()->toArray();

        // Pré-trier nb_signaux DESC pour que le tri par défaut soit gratuit (0ms).
        $nbKeys = array_column($rows, 'nb_signaux');
        array_multisort($nbKeys, SORT_DESC, SORT_NUMERIC, $rows);

        return $rows;
    }

    // =========================================================================

    // =========================================================================
    // Carte géographique
    // =========================================================================

    /**
     * Agrégation des vendeurs potentiels par département (pour les cercles CartographicMap).
     *
     * Retourne un GeographicDataPoint[] avec :
     *   – excellent = nb de vendeurs "tres_probable"
     *   – good      = nb de vendeurs "probable"
     *   – avg_score = score vendeur moyen du département (NULLs ignorés, default 50 si aucun)
     *
     * Pattern 6 (PATTERNS.md) : une seule passe via table dérivée DISTINCT par SIREN.
     * LEFT JOIN IS NULL pour exclure les cédants (même technique que getVendeursPotentiels).
     * scan_year IN (...) active bodacc_scan_year_type_idx.
     */
    public function getVendeurGeographicData(string $famille = ''): Collection
    {
        $cacheKey = 'vendeur.carte_geo.v2.' . md5($famille);
        return Cache::remember($cacheKey, 1800, function () use ($famille) {
            $scanYears    = $this->getModificationScanYears();
            $scanYearsStr = implode(',', array_map('intval', $scanYears));
            $familleSql   = $this->familleSql;
            $familleCond  = $famille !== '' ? "AND ({$familleSql}) = ?" : '';
            $bind         = $famille !== '' ? [$famille] : [];

            $rows = DB::select("
                SELECT
                    IF(LEFT(v.code_postal, 2) IN ('97', '98'), LEFT(v.code_postal, 3), LEFT(v.code_postal, 2)) AS department,
                    COUNT(*)                                                                 AS count,
                    SUM(CASE WHEN v.vendeur_level = 'tres_probable' THEN 1 ELSE 0 END)      AS excellent,
                    SUM(CASE WHEN v.vendeur_level = 'probable'      THEN 1 ELSE 0 END)      AS good,
                    ROUND(COALESCE(AVG(v.vendeur_score), 50), 1)                            AS avg_score
                FROM (
                    SELECT DISTINCT m.siren, m.code_postal, vs.score AS vendeur_score, vs.level AS vendeur_level
                    FROM bodacc_scan m
                    LEFT JOIN (
                        SELECT DISTINCT siren AS cs
                        FROM bodacc_scan
                        WHERE type_annonce = 'cession_fonds'
                          AND scan_year IN (2024, 2025)
                          AND siren IS NOT NULL AND siren != ''
                    ) cessed ON cessed.cs = m.siren
                    LEFT JOIN vendeur_scores vs ON vs.siren = m.siren
                    WHERE m.type_annonce = 'modification'
                      AND m.scan_year IN ({$scanYearsStr})
                      AND m.date_publication >= DATE_SUB(NOW(), INTERVAL 24 MONTH)
                      AND m.siren IS NOT NULL AND m.siren != ''
                      AND cessed.cs IS NULL
                      AND m.code_postal IS NOT NULL AND m.code_postal != ''
                      {$familleCond}
                ) v
                GROUP BY department
                ORDER BY count DESC
            ", $bind);

            return collect($rows)->map(fn($r) => [
                'department' => $r->department,
                'count'      => (int) $r->count,
                'excellent'  => (int) $r->excellent,
                'good'       => (int) $r->good,
                'avg_score'  => (float) $r->avg_score,
            ])->values();
        });
    }

    /**
     * Vendeurs potentiels géolocalisés pour les marqueurs individuels (zoom >= 8).
     *
     * Filtre sur les companies qui ont un score vendeur (vendeur_scores) ET des coordonnées,
     * dans les départements visibles passés en paramètre. Max 300 résultats, triés par score desc.
     * Le score vendeur remplace le score M&A dans CompanyMapData.score/level côté frontend.
     */
    public function getVendeurCompaniesMap(array $departments): array
    {
        if (empty($departments)) {
            return [];
        }

        $cacheKey = 'vendeur.companies_map.v1.' . md5(implode(',', array_map('strval', $departments)));

        return Cache::remember($cacheKey, 3600, function () use ($departments) {
            $query = DB::table('companies AS c')
                ->join('vendeur_scores AS vs', 'vs.siren', '=', 'c.siren')
                ->whereNull('c.deleted_at')
                ->whereNotNull('c.latitude')
                ->whereNotNull('c.longitude')
                ->where(function ($q) use ($departments) {
                    foreach ($departments as $dept) {
                        $q->orWhere('c.postal_code', 'LIKE', substr((string) $dept, 0, 2) . '%');
                    }
                })
                ->select([
                    'c.siren', 'c.name', 'c.city', 'c.health_status', 'c.effectifs',
                    'c.latitude', 'c.longitude',
                    'vs.score AS vendeur_score', 'vs.level AS vendeur_level',
                ])
                ->orderByDesc('vs.score')
                ->limit(300)
                ->get();

            return $query->map(fn($c) => [
                'siren'         => $c->siren,
                'name'          => $c->name,
                'city'          => $c->city,
                'health_status' => $c->health_status,
                'effectifs'     => $c->effectifs,
                'score'         => $c->vendeur_score !== null ? (int) $c->vendeur_score : null,
                'level'         => $c->vendeur_level,
                'latitude'      => (float) $c->latitude,
                'longitude'     => (float) $c->longitude,
            ])->values()->all();
        });
    }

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

    private function attachVendeurScoreData(Collection $rows): Collection
    {
        $sirens = $rows->pluck('siren')->filter()->unique()->values()->toArray();

        if (empty($sirens)) {
            return $rows->map(function ($row) {
                $row->vendeur_score = null;
                $row->vendeur_level = null;
                return $row;
            });
        }

        $vsMap = DB::table('vendeur_scores')
            ->whereIn('siren', $sirens)
            ->select(['siren', 'score as vendeur_score', 'level as vendeur_level'])
            ->get()
            ->keyBy('siren');

        return $rows->map(function ($row) use ($vsMap) {
            $vs = $vsMap[$row->siren] ?? null;
            $row->vendeur_score = $vs?->vendeur_score;
            $row->vendeur_level = $vs?->vendeur_level;
            return $row;
        });
    }

    /**
     * Feed d'annonces officielles BODACC — plans de cession.
     * Source : bodacc_announcements (content LIKE '%plan de cession%')
     * jointure companies pour SIREN + NAF + département.
     *
     * @return array{data: list<array>, total: int, per_page: int, current_page: int, last_page: int}
     */
    public function getAnnonces(array $filters, int $perPage = 25): array
    {
        $page    = max(1, (int) ($filters['page'] ?? 1));
        $search  = trim($filters['search'] ?? '');
        $dept    = trim($filters['departement'] ?? '');
        $famille = trim($filters['famille'] ?? '');

        // Jeu de base complet (≈ 486 annonces) mis en cache : le LIKE '%plan de cession%'
        // est un scan non-indexable de bodacc_announcements (1,12M lignes, ~10s). On ne le
        // paie qu'une fois par TTL ; filtres (search/dept/famille) et pagination en PHP.
        $base = $this->buildAnnoncesBaseSet();

        // ── FILTRES PHP — sémantique identique à l'ancienne requête SQL ──────────
        if ($search !== '') {
            $needle = mb_strtolower($search);
            $base = array_filter($base, function ($r) use ($needle, $search) {
                $nameMatch  = $r['raison_sociale'] !== null
                    && mb_strpos(mb_strtolower($r['raison_sociale']), $needle) !== false;
                $sirenMatch = $r['siren'] !== null && str_starts_with($r['siren'], $search);
                return $nameMatch || $sirenMatch;
            });
        }

        if ($dept !== '') {
            $base = array_filter($base, fn ($r) => $r['departement'] === $dept);
        }

        if ($famille !== '') {
            $base = array_filter($base, fn ($r) => $r['famille'] === $famille);
        }

        $base   = array_values($base);
        $total  = count($base);
        $offset = ($page - 1) * $perPage;

        // Le jeu de base est déjà trié date DESC (ORDER BY dans buildAnnoncesBaseSet).
        $data = array_slice($base, $offset, $perPage);

        return [
            'data'         => $data,
            'total'        => $total,
            'per_page'     => $perPage,
            'current_page' => $page,
            'last_page'    => max(1, (int) ceil($total / $perPage)),
        ];
    }

    /**
     * Départements distincts présents dans les annonces officielles.
     * Dérivé du même jeu de base caché que getAnnonces() — supprime le 2e scan LIKE.
     */
    public function getAnnoncesDepartements(): array
    {
        $depts = [];
        foreach ($this->buildAnnoncesBaseSet() as $r) {
            if (!empty($r['departement'])) {
                $depts[$r['departement']] = true;
            }
        }
        $depts = array_keys($depts);
        sort($depts);

        return $depts;
    }

    /**
     * Jeu de base complet des annonces « plan de cession » (BODACC), enrichi et mis en cache.
     * La famille NAF est calculée en SQL au build → filtrage PHP par égalité ensuite.
     * Cache 30 min — le set ne change qu'au scan BODACC quotidien.
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildAnnoncesBaseSet(): array
    {
        return Cache::remember('vendeur.annonces_base.v1', 1800, function () {
            $familleSql = $this->nafService->buildFamilleSQL('c.naf_code', withDot: true);

            $rows = DB::table('bodacc_announcements AS ba')
                ->leftJoin('companies AS c', function ($join) {
                    $join->on('c.id', '=', 'ba.company_id')
                         ->whereNull('c.deleted_at');
                })
                ->leftJoinSub(
                    DB::table('vendeur_scores')->select(['siren', 'score', 'level']),
                    'vs',
                    fn ($j) => $j->on('vs.siren', '=', 'c.siren')
                )
                ->where('ba.content', 'LIKE', '%plan de cession%')
                ->select([
                    'ba.id',
                    'ba.date',
                    'ba.content',
                    'ba.category',
                    'c.siren',
                    'c.name AS raison_sociale',
                    'c.naf_code AS code_naf',
                    DB::raw("IF(LEFT(c.postal_code, 2) IN ('97', '98'), LEFT(c.postal_code, 3), LEFT(c.postal_code, 2)) AS departement"),
                    'c.city',
                    'vs.score AS vendeur_score',
                    'vs.level AS vendeur_level',
                    DB::raw("({$familleSql}) AS famille"),
                ])
                ->orderByDesc('ba.date')
                ->get();

            return $rows->map(function ($row) {
                $nature = null;
                $parts  = explode(' | ', $row->content ?? '', 4);
                foreach ($parts as $part) {
                    $decoded = json_decode($part, true);
                    if (is_array($decoded) && isset($decoded['nature'])) {
                        $nature = $decoded['nature'];
                        break;
                    }
                }

                return [
                    'id'             => $row->id,
                    'date'           => $row->date,
                    'siren'          => $row->siren,
                    'raison_sociale' => $row->raison_sociale,
                    'code_naf'       => $row->code_naf,
                    'departement'    => $row->departement,
                    'city'           => $row->city,
                    'nature'         => $nature ?? 'Plan de cession',
                    'category'       => $row->category,
                    'vendeur_score'  => $row->vendeur_score !== null ? (int) $row->vendeur_score : null,
                    'vendeur_level'  => $row->vendeur_level,
                    'famille'        => $row->famille,
                ];
            })->values()->all();
        });
    }

    public function getListings(array $filters, int $perPage = 25): array
    {
        $page      = max(1, (int) ($filters['page'] ?? 1));
        $search    = trim($filters['search'] ?? '');
        $dept      = trim($filters['departement'] ?? '');
        $subSource = trim($filters['sub_source'] ?? '');

        $valuationSub = DB::table('company_valuations')
            ->select(['company_id', DB::raw('MAX(valuation_median) AS valuation_median')])
            ->groupBy('company_id');

        // Déduplication JAL/Greffe : pour un même SIREN résolu, on ne garde que la meilleure source
        // Priorité : greffe(1) > jal(2) > transentreprise(3), puis date_publication DESC.
        // Les annonces sans SIREN (Transentreprise) sont toujours incluses (pas de doublon possible).
        $dedupSub = DB::table('listings')
            ->select([
                'id',
                DB::raw("ROW_NUMBER() OVER (
                    PARTITION BY siren
                    ORDER BY CASE source
                        WHEN 'greffe' THEN 1
                        WHEN 'jal'    THEN 2
                        ELSE 3
                    END ASC, date_publication DESC
                ) AS rn"),
            ])
            ->where('is_active', true)
            ->whereNotNull('siren');

        $query = DB::table('listings')
            ->leftJoinSub($dedupSub, 'dedup', fn ($j) => $j->on('dedup.id', '=', 'listings.id'))
            ->leftJoin('companies AS c', function ($j) {
                $j->on('c.siren', '=', 'listings.siren')->whereNull('c.deleted_at');
            })
            ->leftJoin('vendeur_scores AS vs', 'vs.siren', '=', 'listings.siren')
            ->leftJoinSub($valuationSub, 'cv', fn ($j) => $j->on('cv.company_id', '=', 'c.id'))
            ->where('listings.is_active', true)
            ->orderBy('listings.date_publication', 'desc');

        // Filtre sous-source (jal | greffe | transentreprise) — sans filtre = toutes sources combinées
        if ($subSource !== '' && $subSource !== 'all') {
            // Filtre par source spécifique : pas de déduplication inter-sources
            $query->where('listings.source', $subSource);
        } else {
            // Toutes sources combinées : déduplication pour éviter les doublons SIREN JAL/Greffe
            // Transentreprise sans SIREN → toujours inclus (pas de doublon possible)
            // Pour les SIRENs résolus → seulement la meilleure source (rn = 1)
            $query->where(function ($q) {
                $q->whereNull('listings.siren')
                  ->orWhere('dedup.rn', '=', 1);
            });
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('listings.titre', 'LIKE', "%{$search}%")
                  ->orWhere('listings.secteur_raw', 'LIKE', "%{$search}%")
                  ->orWhere('listings.commune', 'LIKE', "%{$search}%");
            });
        }

        if ($dept !== '') {
            $query->where('listings.departement', $dept);
        }

        $total = $query->count();
        $rows  = $query->forPage($page, $perPage)
            ->get([
                'listings.id', 'listings.source', 'listings.titre', 'listings.secteur_raw',
                'listings.departement', 'listings.commune', 'listings.prix_demande',
                'listings.ca_min', 'listings.ca_max', 'listings.motif_cession',
                'listings.date_publication', 'listings.siren', 'listings.url',
                'c.effectifs AS effectifs',
                'vs.score AS vendeur_score',
                'vs.level AS vendeur_level',
                'cv.valuation_median AS valuation_median',
            ]);

        return [
            'data'         => $rows,
            'total'        => $total,
            'per_page'     => $perPage,
            'current_page' => $page,
            'last_page'    => max(1, (int) ceil($total / $perPage)),
        ];
    }

    public function getListingsDepartements(): array
    {
        return DB::table('listings')
            ->where('is_active', true)
            ->whereNotNull('departement')
            ->where('departement', '!=', '')
            ->distinct()
            ->orderBy('departement')
            ->pluck('departement')
            ->values()
            ->all();
    }

}
