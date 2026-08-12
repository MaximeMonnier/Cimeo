<?php

namespace App\Repository;

use App\Models\BodaccScan;
use App\Services\NafService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CessionsRepository
{
    private string $familleSql;
    private string $companyFamilleSql;

    /**
     * Variantes `withDot: false` du CASE WHEN famille — utilisées EXCLUSIVEMENT par
     * les pages Synthèse Marché et Comparaison (méthodes getSyntheseStats /
     * getComparaisonPairData), qui reproduisent à l'identique le comportement des contrôleurs
     * `SyntheseController`/`ComparaisonController` (tous deux construisaient leur famille
     * SQL avec `withDot: false`). ⚠️ Ne PAS confondre avec `$familleSql` (withDot: true)
     * utilisé par AnalyseSectorielle : `withDot: false` classe une partie des codes NAF
     * en « Autres / Non classé » — c'est un quirk préexistant de ces deux pages, conservé
     * pour préserver l'identité des valeurs affichées (OPT-C2). Le « corriger » changerait
     * les répartitions sectorielles → hors périmètre d'une optimisation.
     */
    private string $familleSqlNoDot;
    private string $familleSqlJoinNoDot;

    public function __construct(private NafService $nafService)
    {
        $this->familleSql        = $nafService->buildFamilleSQL('code_naf', withDot: true);
        $this->companyFamilleSql = $nafService->buildFamilleSQL('naf_code', withDot: true);

        $this->familleSqlNoDot     = $nafService->buildFamilleSQL('code_naf', withDot: false);
        $this->familleSqlJoinNoDot = $nafService->buildFamilleSQL('bodacc_scan.code_naf', withDot: false);
    }

    // =========================================================================
    // Page AnalyseSectorielle — cache global (OPT-C1, voir OPTIMISATION.md §14)
    // =========================================================================

    /**
     * Préfixe + version du cache de la page Analyse Sectorielle.
     * Incrémenter si la STRUCTURE du tableau caché change (évite un crash de
     * destructuration sur cache périmé). Historique : v6 = liste positionnelle
     * (closure inline du controller) → v7 = tableau associatif + cache déplacé ici
     * → v8 = clé `age` retirée (panneau supprimé) + `prix_median` ajouté aux secteurs
     * + périmètre « marché » (dédoublonnage + exclusion apports/attributions) et
     * reclassement du type d'acte sur `categorie_vente` (les VALEURS changent).
     */
    private const ANALYSE_CACHE_VERSION = 'v8';

    /**
     * TTL du cache page = 26 h (> 2× l'intervalle quotidien du réchauffage
     * `cessions:warm-analyse`), pour que le cold path ne réapparaisse jamais
     * entre deux warms. Cf. OPTIMISATION.md §3 Stratégie A.
     */
    public const ANALYSE_CACHE_TTL = 93600;

    /**
     * Normalise les filtres bruts vers la forme canonique (mêmes clés, même
     * ordre) utilisée pour calculer la clé de cache. Source de vérité unique
     * partagée par le controller (requête HTTP) et la commande de warm — sans
     * ça, un écart d'ordre ferait diverger le md5 et le warm ne préchaufferait
     * pas la clé réellement lue par les visiteurs.
     */
    public function normalizeAnalyseFilters(array $raw): array
    {
        $year = (int) ($raw['year'] ?? 0);

        return [
            'year'         => in_array($year, self::scanYears(), true) ? $year : 0,
            'type_acte'    => $raw['type_acte'] ?? null,
            'famille'      => $raw['famille'] ?? '',
            'departement'  => $raw['departement'] ?? null,
            'date_min'     => $raw['date_min'] ?? null,
            'date_max'     => $raw['date_max'] ?? null,
            'cession_type' => in_array($raw['cession_type'] ?? null, ['judiciaire', 'amiable'], true)
                                ? $raw['cession_type']
                                : null,
        ];
    }

    /**
     * Clé de cache de la page pour un jeu de filtres normalisé.
     */
    public function analyseCacheKey(array $filters): string
    {
        return 'analyse_sectorielle.' . self::ANALYSE_CACHE_VERSION . '.' . md5(serialize($filters));
    }

    /**
     * Calcule (ou lit depuis le cache) les 6 panels de la page Analyse Sectorielle.
     * Centralise les 6 appels repository + le Cache::remember — lu à la fois par
     * `AnalyseSectorielleController::page()` (requête HTTP) et par la commande
     * `cessions:warm-analyse` (réchauffage hors requête).
     *
     * @param array $filters Filtres déjà normalisés via normalizeAnalyseFilters().
     */
    public function getAnalyseData(array $filters): array
    {
        return Cache::remember($this->analyseCacheKey($filters), self::ANALYSE_CACHE_TTL, fn () => [
            'secteurs'       => $this->getSecteurs($filters),
            'carte'          => $this->getCarte($filters),
            'mensuel'        => $this->getMensuel($filters, []),
            'naf_codes'      => $this->getNafCodes(array_merge($filters, ['top' => 30])),
            'age_dirigeants' => $this->getAgeDirigeants($filters),
        ]);
    }

    // =========================================================================
    // Méthodes AnalyseSectorielle
    // =========================================================================

    /**
     * Top secteurs avec variation vs mois précédent.
     *
     * @param array $filters keys: year, type_acte, famille, departement, date_min, date_max
     */
    public function getSecteurs(array $filters): Collection
    {
        $base  = $this->buildBaseQuery($filters);
        $total = (clone $base)->count();

        if ($total === 0) {
            return collect();
        }

        $rows = (clone $base)
            ->selectRaw($this->familleSql . " AS famille, COUNT(*) AS cnt,
                SUM(CASE WHEN inpi_enriched_at IS NOT NULL THEN 1 ELSE 0 END) AS inpi_cnt,
                ROUND(AVG(CASE WHEN capital_social > 0 THEN capital_social END)) AS capital_moyen,
                ROUND(AVG(CASE WHEN prix_cession > 0 THEN prix_cession END)) AS prix_moyen,
                SUM(CASE WHEN cession_type = 'judiciaire' THEN 1 ELSE 0 END) AS judiciaire_cnt,
                SUM(CASE WHEN cession_type = 'amiable' THEN 1 ELSE 0 END) AS amiable_cnt")
            ->groupBy('famille')
            ->orderByDesc('cnt')
            ->get();

        $prixMedianByFamille = $this->getPrixMedianByFamille($base);

        $deptByFamille = (clone $base)
            ->whereNotNull('code_postal')
            ->where('code_postal', '!=', '')
            ->selectRaw($this->familleSql . " AS famille, LEFT(code_postal,2) AS dept, COUNT(*) AS cnt")
            ->groupBy('famille', 'dept')
            ->orderByDesc('cnt')
            ->get()
            ->groupBy('famille')
            ->map(fn($g) => $g->first()->dept);

        $lastMonths = (clone $base)
            ->whereNotNull('date_publication')
            ->selectRaw('YEAR(date_publication) AS annee, MONTH(date_publication) AS mois')
            ->groupBy('annee', 'mois')
            ->orderByDesc('annee')
            ->orderByDesc('mois')
            ->limit(2)
            ->get()
            ->values();

        $variationMap = [];
        if ($lastMonths->count() === 2) {
            $currentPeriod  = $lastMonths[0];
            $previousPeriod = $lastMonths[1];

            $monthData = (clone $base)
                ->where(function ($query) use ($currentPeriod, $previousPeriod) {
                    $query
                        ->where(function ($q) use ($currentPeriod) {
                            $q->whereYear('date_publication', $currentPeriod->annee)
                                ->whereMonth('date_publication', $currentPeriod->mois);
                        })
                        ->orWhere(function ($q) use ($previousPeriod) {
                            $q->whereYear('date_publication', $previousPeriod->annee)
                                ->whereMonth('date_publication', $previousPeriod->mois);
                        });
                })
                ->selectRaw($this->familleSql . ' AS famille, YEAR(date_publication) AS annee, MONTH(date_publication) AS mois, COUNT(*) AS cnt')
                ->groupBy('famille', 'annee', 'mois')
                ->get()
                ->groupBy('famille');

            foreach ($monthData as $famille => $months) {
                $cur = $months->first(function ($row) use ($currentPeriod) {
                    return (int) $row->annee === (int) $currentPeriod->annee
                        && (int) $row->mois === (int) $currentPeriod->mois;
                })?->cnt ?? 0;

                $prev = $months->first(function ($row) use ($previousPeriod) {
                    return (int) $row->annee === (int) $previousPeriod->annee
                        && (int) $row->mois === (int) $previousPeriod->mois;
                })?->cnt ?? 0;

                $variationMap[$famille] = $prev > 0 ? round(($cur - $prev) / $prev * 100, 1) : null;
            }
        }

        $repriseData = DB::table('companies')
            ->leftJoin('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
            ->whereNull('companies.deleted_at')
            ->where('companies.is_target', true)
            ->selectRaw($this->companyFamilleSql . ' AS famille, COUNT(*) AS reprise_count, ROUND(AVG(opportunity_scores.score), 1) AS avg_score')
            ->groupBy('famille')
            ->get()
            ->keyBy('famille');

        return $rows->map(fn($r) => [
            'famille'               => $r->famille,
            'count'                 => (int) $r->cnt,
            'pct'                   => round($r->cnt / $total * 100, 1),
            'top_departement'       => $deptByFamille[$r->famille] ?? null,
            'variation_mensuelle'   => $variationMap[$r->famille] ?? null,
            'inpi_pct'              => $r->cnt > 0 ? round((int) $r->inpi_cnt / $r->cnt * 100, 1) : 0.0,
            'capital_moyen'         => $r->capital_moyen !== null ? (int) $r->capital_moyen : null,
            'prix_median'           => isset($prixMedianByFamille[$r->famille])
                                        ? (int) $prixMedianByFamille[$r->famille]
                                        : null,
            'prix_moyen'            => $r->prix_moyen !== null ? (int) $r->prix_moyen : null,
            'reprise_count'         => (int) ($repriseData[$r->famille]?->reprise_count ?? 0),
            'reprise_avg_score'     => isset($repriseData[$r->famille]?->avg_score)
                                        ? (float) $repriseData[$r->famille]->avg_score
                                        : null,
            'reprise_sector_filter' => $this->nafService->familleToNafFilter($r->famille),
            'judiciaire_cnt'        => (int) ($r->judiciaire_cnt ?? 0),
            'amiable_cnt'           => (int) ($r->amiable_cnt ?? 0),
        ]);
    }

    /**
     * Prix MÉDIAN de cession par famille NAF.
     *
     * La moyenne est inexploitable sur ce jeu : la distribution est très asymétrique
     * (quelques cessions à 280–400 M€ contre une masse à 50–150 k€). Mesuré sur la base,
     * la moyenne « bondit » de 232 k€ (2022) à 340 k€ (2023) alors que la distribution
     * par tranche est quasi immobile — l'écart est un pur artefact d'outliers. La médiane
     * décrit le marché réel ; la moyenne est conservée à côté pour repérer ces outliers.
     *
     * Médiane par groupe en une passe (MySQL 8) : ROW_NUMBER + COUNT en window sur la
     * partition famille, puis moyenne des 1 ou 2 valeurs centrales (gère pair et impair).
     *
     * @param  \Illuminate\Database\Eloquent\Builder $base Requête de base déjà filtrée.
     * @return \Illuminate\Support\Collection<string, float> famille => prix médian
     */
    private function getPrixMedianByFamille($base): Collection
    {
        $inner = (clone $base)
            ->where('prix_cession', '>', 0)
            ->selectRaw(
                $this->familleSql . ' AS famille, prix_cession,'
                . ' ROW_NUMBER() OVER (PARTITION BY ' . $this->familleSql . ' ORDER BY prix_cession) AS rn,'
                . ' COUNT(*)     OVER (PARTITION BY ' . $this->familleSql . ') AS cnt',
            );

        return DB::query()
            ->fromSub($inner, 'p')
            ->whereRaw('p.rn IN (FLOOR((p.cnt + 1) / 2), CEIL((p.cnt + 1) / 2))')
            ->selectRaw('p.famille, ROUND(AVG(p.prix_cession)) AS prix_median')
            ->groupBy('p.famille')
            ->pluck('prix_median', 'famille');
    }

    /**
     * Évolution mensuelle par famille.
     *
     * @param array $filters  keys: year, type_acte, date_min, date_max
     * @param array $familles Filtrer sur ces familles (optionnel)
     */
    public function getMensuel(array $filters, array $familles = []): array
    {
        $base = $this->buildBaseQuery($filters, withDept: false);

        $query = (clone $base)
            ->selectRaw($this->familleSql . ' AS famille, MONTH(date_publication) AS mois, COUNT(*) AS cnt')
            ->whereNotNull('date_publication')
            ->groupBy('famille', 'mois')
            ->orderBy('mois')
            ->orderByDesc('cnt');

        $raw = $query->get();

        if (!empty($familles)) {
            $raw = $raw->filter(fn($r) => in_array($r->famille, $familles, true))->values();
        }

        $families  = $raw->pluck('famille')->unique()->values();
        $byFamille = $raw->groupBy('famille');

        $result = [];
        foreach ($families as $fam) {
            $monthMap = $byFamille[$fam]?->keyBy('mois') ?? collect();
            for ($m = 1; $m <= 12; $m++) {
                $result[] = [
                    'famille' => $fam,
                    'mois'    => $m,
                    'count'   => (int) ($monthMap[$m]?->cnt ?? 0),
                ];
            }
        }

        return $result;
    }

    /**
     * Données par département pour la carte de chaleur.
     *
     * @param array $filters keys: year, type_acte, date_min, date_max, famille
     */
    public function getCarte(array $filters): Collection
    {
        $base = $this->buildBaseQuery($filters, withDept: false);

        $familleFilter = $filters['famille'] ?? null;
        if ($familleFilter) {
            $base->whereRaw($this->familleSql . ' = ?', [$familleFilter]);
        }

        $counts = (clone $base)
            ->whereNotNull('code_postal')
            ->where('code_postal', '!=', '')
            ->selectRaw("LEFT(code_postal, 2) AS dept, COUNT(*) AS cnt")
            ->groupBy('dept')
            ->orderByDesc('cnt')
            ->pluck('cnt', 'dept');

        $topFamilles = (clone $base)
            ->whereNotNull('code_postal')
            ->where('code_postal', '!=', '')
            ->selectRaw("LEFT(code_postal, 2) AS dept, " . $this->familleSql . " AS famille, COUNT(*) AS cnt")
            ->groupBy('dept', 'famille')
            ->orderByDesc('cnt')
            ->get()
            ->groupBy('dept')
            ->map(fn($g) => $g->first()->famille);

        return $counts->map(fn($cnt, $dept) => [
            'departement' => $dept,
            'count'       => (int) $cnt,
            'top_famille' => $topFamilles[$dept] ?? null,
        ])->values();
    }

    /**
     * Distribution par code NAF individuel (sous-classe 5 caractères).
     *
     * @param array $filters keys: year, famille, top
     */
    public function getNafCodes(array $filters): Collection
    {
        $year        = (int) ($filters['year'] ?? 0);
        $famille     = $filters['famille'] ?? null;
        $top         = min(100, max(5, (int) ($filters['top'] ?? 30)));
        $cessionType = $filters['cession_type'] ?? null;
        $yearKey     = in_array($year, self::scanYears()) ? $year : 'all';

        $cacheKey = "naf_codes_{$yearKey}_" . md5((string) $famille . ($cessionType ? ('_ct_' . $cessionType) : '')) . "_{$top}";

        return Cache::remember($cacheKey, 1800, function () use ($year, $famille, $top, $cessionType) {
            $query = BodaccScan::where('type_annonce', 'cession_fonds')
                ->whereNotIn('sous_type', ['rectificatif', 'annulation'])
                ->whereNotNull('code_naf')
                ->where('code_naf', '!=', '');

            $this->applyMarketScope($query);

            if (in_array($year, self::scanYears())) {
                $query->where('scan_year', $year);
            } else {
                $query->whereIn('scan_year', self::scanYears());
            }

            if ($famille) {
                $query->whereRaw($this->familleSql . ' = ?', [$famille]);
            }
            if ($cessionType) {
                $query->where('cession_type', $cessionType);
            }

            $total = (clone $query)->count();

            return $query
                ->selectRaw('code_naf, COUNT(*) as cnt')
                ->groupBy('code_naf')
                ->orderByDesc('cnt')
                ->limit($top)
                ->get()
                ->map(fn($r) => [
                    'code'    => $r->code_naf,
                    'label'   => $this->nafService->getLibelle($r->code_naf),
                    'famille' => $this->nafService->famille($r->code_naf),
                    'count'   => (int) $r->cnt,
                    'pct'     => $total > 0 ? round($r->cnt / $total * 100, 1) : 0.0,
                ])->values();
        });
    }

    /*
     * getAgeDistribution() SUPPRIMÉE (juin 2026) — avec le panneau « Âge de l'entreprise
     * au moment de la cession » qu'elle alimentait seule. Elle mesurait l'âge de la société
     * ACQUÉREUSE (le SIREN de l'annonce est celui de l'acheteur), le plus souvent créée pour
     * l'opération — un artefact du mode de publication BODACC, pas un indicateur de marché.
     */

    /**
     * Profil démographique des dirigeants : âge moyen global + par famille NAF.
     * Source : date_naissance_dirigeant (VARCHAR "YYYY-MM") sur bodacc_scan.
     *
     * @return array{global: array, par_famille: array, couverture_pct: float}
     */
    public function getAgeDirigeants(array $filters): array
    {
        $year        = (int) ($filters['year'] ?? 0);
        $famille     = $filters['famille'] ?? '';
        $cessionType = $filters['cession_type'] ?? null;
        $yearKey     = in_array($year, self::scanYears()) ? $year : 'all';

        $cacheKey = "age_dirigeants_{$yearKey}_" . md5((string) $famille . ($cessionType ? '_ct_' . $cessionType : ''));

        return Cache::remember($cacheKey, 1800, function () use ($year, $famille, $cessionType) {
            $ageSql = "COALESCE(YEAR(date_publication), scan_year) - CAST(SUBSTRING(date_naissance_dirigeant, 1, 4) AS UNSIGNED)";

            $scopeQuery = DB::table('bodacc_scan')
                ->where('type_annonce', 'cession_fonds')
                ->whereNotIn('sous_type', ['rectificatif', 'annulation']);

            $this->applyMarketScope($scopeQuery);

            if (in_array($year, self::scanYears())) {
                $scopeQuery->where('scan_year', $year);
            } else {
                $scopeQuery->whereIn('scan_year', self::scanYears());
            }

            if ($famille) {
                $scopeQuery->whereRaw($this->familleSql . ' = ?', [$famille]);
            }
            if ($cessionType) {
                $scopeQuery->where('cession_type', $cessionType);
            }

            $baseQuery = (clone $scopeQuery)
                ->whereNotNull('date_naissance_dirigeant')
                ->where('date_naissance_dirigeant', '!=', '')
                ->whereRaw("CAST(SUBSTRING(date_naissance_dirigeant, 1, 4) AS UNSIGNED) BETWEEN 1930 AND 2005");

            $global = (clone $baseQuery)
                ->selectRaw("
                    ROUND(AVG($ageSql))                                                   AS age_moyen,
                    SUM(CASE WHEN $ageSql < 45 THEN 1 ELSE 0 END)                        AS age_moins_45,
                    SUM(CASE WHEN $ageSql BETWEEN 45 AND 54 THEN 1 ELSE 0 END)            AS age_45_54,
                    SUM(CASE WHEN $ageSql BETWEEN 55 AND 64 THEN 1 ELSE 0 END)            AS age_55_64,
                    SUM(CASE WHEN $ageSql >= 65 THEN 1 ELSE 0 END)                        AS age_65_plus,
                    COUNT(*)                                                               AS avec_age
                ")
                ->first();

            $total = (clone $scopeQuery)->count();

            $parFamille = (clone $baseQuery)
                ->selectRaw("
                    {$this->familleSql} AS famille,
                    ROUND(AVG($ageSql))                                         AS age_moyen,
                    SUM(CASE WHEN $ageSql >= 55 THEN 1 ELSE 0 END)             AS age_senior,
                    COUNT(*)                                                    AS avec_age
                ")
                ->groupBy('famille')
                ->orderBy('famille')
                ->get()
                ->map(fn($r) => [
                    'famille'    => $r->famille,
                    'age_moyen'  => (int) $r->age_moyen,
                    'age_senior' => (int) $r->age_senior,
                    'avec_age'   => (int) $r->avec_age,
                    'pct_senior' => $r->avec_age > 0 ? round($r->age_senior / $r->avec_age * 100) : 0,
                ])
                ->values()
                ->all();

            $avecAge = (int) ($global->avec_age ?? 0);

            return [
                'global' => [
                    'age_moyen'    => $global ? (int) $global->age_moyen : null,
                    'age_moins_45' => (int) ($global->age_moins_45 ?? 0),
                    'age_45_54'    => (int) ($global->age_45_54 ?? 0),
                    'age_55_64'    => (int) ($global->age_55_64 ?? 0),
                    'age_65_plus'  => (int) ($global->age_65_plus ?? 0),
                    'avec_age'     => $avecAge,
                ],
                'par_famille'    => $parFamille,
                'couverture_pct' => $total > 0 ? round($avecAge / $total * 100, 1) : 0.0,
            ];
        });
    }

    /**
     * Signaux pré-cession : stats historiques + vendeurs potentiels.
     *
     * @param array $filters keys: year, famille
     * @return array{stats: array, signaux_actifs: Collection}
     */
    public function getSignaux(array $filters): array
    {
        $year    = $filters['year'] ?? 2025;
        $famille = $filters['famille'] ?? '';

        // v4 : ajout in_db (check companies table pour le lien fiche)
        $cacheKey = "signaux_precession_v4_{$year}_" . md5((string) $famille);

        return Cache::remember($cacheKey, 1800, function () use ($year, $famille) {
            $cessionQuery = "
                SELECT c.siren, c.date_publication as date_cession
                FROM bodacc_scan c
                WHERE c.type_annonce = 'cession_fonds'
                  AND c.scan_year = {$year}
                  AND c.date_publication IS NOT NULL
            ";
            if ($famille) {
                $sqlFamille    = $this->familleSql;
                $cessionQuery .= " AND ({$sqlFamille}) = " . DB::getPdo()->quote($famille);
            }

            $statsRow = DB::selectOne("
                SELECT
                    COUNT(DISTINCT c.siren)                                                         AS total_cessions,
                    COUNT(DISTINCT CASE WHEN m.siren IS NOT NULL THEN c.siren END)                  AS avec_signal,
                    COUNT(DISTINCT CASE WHEN m_admin.siren IS NOT NULL THEN c.siren END)            AS signal_admin,
                    COUNT(DISTINCT CASE WHEN m_capital.siren IS NOT NULL THEN c.siren END)          AS signal_capital,
                    COUNT(DISTINCT CASE WHEN m_siege.siren IS NOT NULL THEN c.siren END)            AS signal_siege
                FROM ({$cessionQuery}) c
                LEFT JOIN bodacc_scan m
                    ON  m.siren = c.siren
                    AND m.type_annonce = 'modification'
                    AND m.date_publication < c.date_cession
                    AND m.date_publication >= DATE_SUB(c.date_cession, INTERVAL 12 MONTH)
                LEFT JOIN bodacc_scan m_admin
                    ON  m_admin.siren = c.siren
                    AND m_admin.type_annonce = 'modification'
                    AND JSON_UNQUOTE(JSON_EXTRACT(m_admin.bodacc_raw, '$.fields.modificationsgenerales')) LIKE '%administrat%'
                    AND m_admin.date_publication < c.date_cession
                    AND m_admin.date_publication >= DATE_SUB(c.date_cession, INTERVAL 12 MONTH)
                LEFT JOIN bodacc_scan m_capital
                    ON  m_capital.siren = c.siren
                    AND m_capital.type_annonce = 'modification'
                    AND JSON_UNQUOTE(JSON_EXTRACT(m_capital.bodacc_raw, '$.fields.modificationsgenerales')) LIKE '%capital%'
                    AND m_capital.date_publication < c.date_cession
                    AND m_capital.date_publication >= DATE_SUB(c.date_cession, INTERVAL 12 MONTH)
                LEFT JOIN bodacc_scan m_siege
                    ON  m_siege.siren = c.siren
                    AND m_siege.type_annonce = 'modification'
                    AND JSON_UNQUOTE(JSON_EXTRACT(m_siege.bodacc_raw, '$.fields.modificationsgenerales')) LIKE '%siège%'
                    AND m_siege.date_publication < c.date_cession
                    AND m_siege.date_publication >= DATE_SUB(c.date_cession, INTERVAL 12 MONTH)
            ");

            $total = (int) ($statsRow->total_cessions ?? 0);
            $stats = [
                'total_cessions'  => $total,
                'avec_signal'     => (int) ($statsRow->avec_signal ?? 0),
                'pct_avec_signal' => $total > 0 ? round(($statsRow->avec_signal / $total) * 100, 1) : 0,
                'signal_admin'    => (int) ($statsRow->signal_admin ?? 0),
                'pct_admin'       => $total > 0 ? round(($statsRow->signal_admin / $total) * 100, 1) : 0,
                'signal_capital'  => (int) ($statsRow->signal_capital ?? 0),
                'pct_capital'     => $total > 0 ? round(($statsRow->signal_capital / $total) * 100, 1) : 0,
                'signal_siege'    => (int) ($statsRow->signal_siege ?? 0),
                'pct_siege'       => $total > 0 ? round(($statsRow->signal_siege / $total) * 100, 1) : 0,
            ];

            $signauxActifsQuery = DB::table('bodacc_scan AS m')
                ->select([
                    'm.siren',
                    DB::raw("MAX(COALESCE(
                        NULLIF(TRIM(m.raison_sociale), ''),
                        NULLIF(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.commercant')), ''),
                        JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.denomination'))
                    )) AS commercant"),
                    DB::raw('MAX(m.date_publication) AS derniere_modification'),
                    DB::raw('MAX(m.code_naf) AS code_naf'),
                    DB::raw("LEFT(MAX(m.code_postal), 2) AS departement"),
                    DB::raw('COUNT(*) AS nb_modifications'),
                ])
                ->where('m.type_annonce', 'modification')
                ->where('m.date_publication', '>=', DB::raw('DATE_SUB(NOW(), INTERVAL 12 MONTH)'))
                ->whereNotIn('m.siren', function($sub) {
                    $sub->select('siren')
                        ->from('bodacc_scan')
                        ->where('type_annonce', 'cession_fonds')
                        ->whereIn('scan_year', [2024, 2025]);
                })
                ->whereNotNull('m.siren')
                ->where('m.siren', '!=', '');

            if ($famille) {
                $signauxActifsQuery->whereRaw($this->familleSql . ' = ?', [$famille]);
            }

            $rawRows = $signauxActifsQuery
                ->groupBy('m.siren')
                ->orderByDesc('nb_modifications')
                ->orderByDesc('derniere_modification')
                ->limit(30)
                ->get();

            $sirensActifs = $rawRows->pluck('siren')->filter()->values()->all();
            $inDbActifs   = $sirensActifs
                ? DB::table('companies')->whereIn('siren', $sirensActifs)->whereNull('deleted_at')->pluck('siren')->flip()->all()
                : [];

            $signauxActifs = $rawRows->map(fn($r) => [
                'siren'                  => $r->siren,
                'nom'                    => $r->commercant,
                'derniere_modification'  => $r->derniere_modification,
                'code_naf'               => $r->code_naf,
                'famille'                => $r->code_naf ? $this->nafService->famille($r->code_naf) : null,
                'departement'            => $r->departement,
                'nb_modifications'       => (int) $r->nb_modifications,
                'in_db'                  => isset($inDbActifs[$r->siren]),
            ]);

            return ['stats' => $stats, 'signaux_actifs' => $signauxActifs];
        });
    }

    /**
     * Top acquéreurs actifs identifiés dans les annonces BODACC cession_fonds.
     *
     * @param array $filters keys: year, famille, top
     */
    public function getAcquereurs(array $filters): array
    {
        $year        = $filters['year'] ?? 2025;
        $famille     = $filters['famille'] ?? '';
        $top         = min(50, max(5, (int) ($filters['top'] ?? 20)));
        $cessionType = $filters['cession_type'] ?? null;

        $cacheKey = "acquereurs_v2_{$year}_" . md5((string) $famille . ($cessionType ? ('_ct_' . $cessionType) : '')) . "_{$top}";

        return Cache::remember($cacheKey, 1800, function () use ($year, $famille, $top, $cessionType) {
            $query = BodaccScan::where('scan_year', $year)
                ->where('type_annonce', 'cession_fonds')
                ->whereNotIn('sous_type', ['rectificatif', 'annulation'])
                ->whereNotNull('bodacc_raw')
                ->selectRaw("
                    JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.listepersonnes')) AS lp_str,
                    code_naf,
                    LEFT(code_postal, 2) AS dept
                ");

            if ($famille) {
                $query->whereRaw($this->familleSql . ' = ?', [$famille]);
            }
            if ($cessionType) {
                $query->where('cession_type', $cessionType);
            }

            $acquereurs = [];

            $query->chunk(2000, function($rows) use (&$acquereurs) {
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
                        $acquereurs[$key] = ['nom' => $denom, 'siren' => $siren, 'type_personne' => $typePersonne, 'count' => 0, 'depts' => []];
                    }
                    $acquereurs[$key]['count']++;
                    if ($row->dept) {
                        $acquereurs[$key]['depts'][$row->dept] = ($acquereurs[$key]['depts'][$row->dept] ?? 0) + 1;
                    }
                }
            });

            usort($acquereurs, fn($a, $b) => $b['count'] - $a['count']);

            $result = array_values(array_map(function($a) {
                arsort($a['depts']);
                $a['top_departement'] = array_key_first($a['depts']) ?? null;
                $a['nb_departements'] = count($a['depts']);
                unset($a['depts']);
                return $a;
            }, array_slice($acquereurs, 0, $top)));

            $sirensAcq = array_filter(array_column($result, 'siren'));
            $inDbAcq   = $sirensAcq
                ? DB::table('companies')->whereIn('siren', array_values($sirensAcq))->whereNull('deleted_at')->pluck('siren')->flip()->all()
                : [];
            foreach ($result as &$row) {
                $row['in_db'] = $row['siren'] !== '' && isset($inDbAcq[$row['siren']]);
            }
            unset($row);

            return $result;
        });
    }

    /**
     * Top acquéreurs par volume de cessions (SUM prix_cession) — utilise les colonnes dédiées.
     *
     * @param int $year
     * @param int $top  Nombre de résultats (max 20)
     */
    public function getTopAcquereursByVolume(int $year, int $top = 10): array
    {
        $top = min(20, max(5, $top));

        return Cache::remember("top_acquereurs_volume_{$year}_{$top}", 3600, function () use ($year, $top) {
            $rows = DB::select("
                SELECT
                    siren_acheteur,
                    MAX(nom_acheteur)         AS nom_acheteur,
                    COUNT(*)                  AS nb_acquisitions,
                    SUM(prix_cession)         AS volume_total,
                    ROUND(AVG(prix_cession))  AS prix_moyen
                FROM bodacc_scan
                WHERE scan_year = ?
                  AND type_annonce = 'cession_fonds'
                  AND sous_type NOT IN ('rectificatif', 'annulation')
                  AND siren_acheteur IS NOT NULL
                  AND siren_acheteur != ''
                  AND prix_cession > 0
                GROUP BY siren_acheteur
                ORDER BY volume_total DESC
                LIMIT ?
            ", [$year, $top]);

            return array_map(fn ($r) => [
                'siren_acheteur'  => $r->siren_acheteur,
                'nom_acheteur'    => $r->nom_acheteur,
                'nb_acquisitions' => (int)   $r->nb_acquisitions,
                'volume_total'    => (float) $r->volume_total,
                'prix_moyen'      => (float) $r->prix_moyen,
            ], $rows);
        });
    }

    // =========================================================================
    // Page Synthèse Marché + page Comparaison (OPT-C2, voir OPTIMISATION.md §20)
    //
    // Calcul + Cache::remember déplacés des contrôleurs SyntheseController /
    // ComparaisonController vers le repository (PATTERNS.md §1/§2 — zéro agrégation
    // dans le controller). Réchauffés hors requête HTTP par `cessions:warm-marche`
    // (cron 11:50). Stratégie A (réchauffage de cache) — OPTIMISATION.md §3.
    // =========================================================================

    /**
     * TTL des caches Synthèse + Comparaison = 26 h (> 2× l'intervalle quotidien du
     * réchauffage `cessions:warm-marche`), pour que le cold path (~26 s Synthèse /
     * ~13 s Comparaison) ne réapparaisse jamais entre deux warms. Cf. OPT-C1 (§14).
     */
    public const MARCHE_CACHE_TTL = 93600;

    /** Années standards à préchauffer (vue par défaut Synthèse = year=0). */
    /**
     * Années de scan valides du Module Cessions — **source de vérité unique**.
     *
     * ⚠️ Dynamique, et non une liste figée : le cron `bodacc:scan-year <année courante>`
     * (ajouté août 2026, 21:00) alimente `bodacc_scan` sur l'année en cours. Une liste
     * codée en dur `[2022…2025]` rendait ces lignes **invisibles partout** — y compris
     * dans la vue « Toutes années » (`year=0`), qui filtre `whereIn('scan_year', …)`.
     * Constaté le 12/08/2026 : 2 473 cessions 2026 en base, affichées nulle part.
     *
     * Toute nouvelle validation d'année doit passer par ici (ou par `warmYears()`),
     * jamais par un `in_array($year, [0, 2022, …])` recopié.
     */
    public static function scanYears(): array
    {
        return range(self::FIRST_SCAN_YEAR, (int) date('Y'));
    }

    /** Années acceptées en entrée utilisateur : les années de scan + 0 (= toutes). */
    public static function selectableYears(): array
    {
        return array_merge([0], self::scanYears());
    }

    /** Jeux d'années à préchauffer (commandes `cessions:warm-*`). */
    public static function warmYears(): array
    {
        return self::selectableYears();
    }

    /**
     * Référence Altares — cessions de fonds BODACC (source : Baromètre Altares).
     * ⚠️ Dupliqué depuis ComparaisonController (qui le conserve pour les endpoints
     * de réconciliation `stats`/`export`) — table de référence statique, 4 entrées.
     */
    private const ALTARES_REF = [
        2025 => 31700,
        2024 => 31703,
        2023 => null,
        2022 => null,
    ];

    // ── Synthèse Marché ──────────────────────────────────────────────────────

    /**
     * Données complètes de la page Synthèse Marché (stats + carte + top acquéreurs).
     * Lu par SyntheseController::index() (requête HTTP) ET par `cessions:warm-marche`.
     * year=0 → toutes les années confondues (2022–2025).
     */
    public function getSyntheseData(int $year): array
    {
        return [
            'stats'      => $this->getSyntheseStats($year),
            'carte'      => $this->getSyntheseCarte($year),
            'acquereurs' => $this->getTopAcquereursByVolume($year, 10),
        ];
    }

    /**
     * KPIs de synthèse : cessions, procédures, intersection, valeur marché, top secteurs.
     * Déplacé depuis SyntheseController::computeStats() — clé inchangée (partagée avec
     * StatsController::page() / vueEnsemble), TTL porté de 3600 s à 26 h (réchauffé).
     */
    public function getSyntheseStats(int $year): array
    {
        return Cache::remember("module_cessions_synthese_{$year}", self::MARCHE_CACHE_TTL, function () use ($year) {
            $allYears = $year === 0;

            // ── 1. Cessions ──────────────────────────────────────────────────
            if ($allYears) {
                $cessionsTotal    = (int) DB::selectOne("
                    SELECT COUNT(*) AS cnt FROM bodacc_scan
                    WHERE type_annonce = 'cession_fonds'
                      AND sous_type NOT IN ('rectificatif', 'annulation')
                ")->cnt;
                $cessionsPrevYear = 0;
            } else {
                $cessionsTotal = (int) DB::selectOne("
                    SELECT COUNT(*) AS cnt FROM bodacc_scan
                    WHERE scan_year = ? AND type_annonce = 'cession_fonds'
                      AND sous_type NOT IN ('rectificatif', 'annulation')
                ", [$year])->cnt;
                $cessionsPrevYear = (int) DB::selectOne("
                    SELECT COUNT(*) AS cnt FROM bodacc_scan
                    WHERE scan_year = ? AND type_annonce = 'cession_fonds'
                      AND sous_type NOT IN ('rectificatif', 'annulation')
                ", [$year - 1])->cnt;
            }

            // ── 2. Procédures ────────────────────────────────────────────────
            if ($allYears) {
                $proceduresTotal    = (int) DB::selectOne("
                    SELECT COUNT(*) AS cnt FROM companies WHERE deleted_at IS NULL AND is_target = 1
                ")->cnt;
                $proceduresPrevYear = 0;
            } else {
                $proceduresRow = DB::selectOne("
                    SELECT
                        SUM(YEAR(procedure_date) = ?) AS current_year,
                        SUM(YEAR(procedure_date) = ?) AS prev_year
                    FROM companies
                    WHERE deleted_at IS NULL AND is_target = 1
                ", [$year, $year - 1]);
                $proceduresTotal    = (int) ($proceduresRow->current_year ?? 0);
                $proceduresPrevYear = (int) ($proceduresRow->prev_year   ?? 0);
            }

            // ── 3+4. Intersection + Valorisations ────────────────────────────
            if ($allYears) {
                $combined = DB::selectOne("
                    SELECT
                        COUNT(DISTINCT c.id)     AS intersection_count,
                        SUM(cv.valuation_min)    AS valeur_min,
                        SUM(cv.valuation_median) AS valeur_median,
                        SUM(cv.valuation_max)    AS valeur_max,
                        COUNT(cv.id)             AS nb_valorisees
                    FROM companies c
                    INNER JOIN (
                        SELECT DISTINCT siren FROM bodacc_scan
                        WHERE type_annonce = 'cession_fonds'
                          AND sous_type NOT IN ('rectificatif', 'annulation')
                          AND siren IS NOT NULL AND siren != ''
                    ) bs ON bs.siren = c.siren
                    LEFT JOIN company_valuations cv ON cv.company_id = c.id
                    WHERE c.deleted_at IS NULL AND c.is_target = 1
                ");
            } else {
                $combined = DB::selectOne("
                    SELECT
                        COUNT(*)              AS intersection_count,
                        SUM(cv.valuation_min)    AS valeur_min,
                        SUM(cv.valuation_median) AS valeur_median,
                        SUM(cv.valuation_max)    AS valeur_max,
                        COUNT(cv.id)          AS nb_valorisees
                    FROM companies c
                    INNER JOIN (
                        SELECT DISTINCT siren FROM bodacc_scan
                        WHERE scan_year = ?
                          AND type_annonce = 'cession_fonds'
                          AND sous_type NOT IN ('rectificatif', 'annulation')
                          AND siren IS NOT NULL AND siren != ''
                    ) bs ON bs.siren = c.siren
                    LEFT JOIN company_valuations cv ON cv.company_id = c.id
                    WHERE c.deleted_at IS NULL AND c.is_target = 1
                ", [$year]);
            }

            $intersectionCount = (int) ($combined->intersection_count ?? 0);
            $nbValorisees      = (int) ($combined->nb_valorisees ?? 0);
            $tauxCouverture    = $intersectionCount > 0
                ? round($nbValorisees / $intersectionCount * 100, 1)
                : 0.0;

            // ── 4c. Volume réel BODACC ───────────────────────────────────────
            $vrSql = $allYears
                ? "SELECT COUNT(*) AS nb_avec_prix, SUM(prix_cession) AS volume_total,
                       ROUND(AVG(prix_cession)) AS prix_moyen,
                       SUM(CASE WHEN prix_cession < 100000   THEN 1 ELSE 0 END) AS tranche_inf_100k,
                       SUM(CASE WHEN prix_cession BETWEEN 100000 AND 499999  THEN 1 ELSE 0 END) AS tranche_100k_500k,
                       SUM(CASE WHEN prix_cession BETWEEN 500000 AND 1999999 THEN 1 ELSE 0 END) AS tranche_500k_2m,
                       SUM(CASE WHEN prix_cession >= 2000000 THEN 1 ELSE 0 END) AS tranche_sup_2m
                   FROM bodacc_scan WHERE type_annonce = 'cession_fonds' AND prix_cession > 0"
                : "SELECT COUNT(*) AS nb_avec_prix, SUM(prix_cession) AS volume_total,
                       ROUND(AVG(prix_cession)) AS prix_moyen,
                       SUM(CASE WHEN prix_cession < 100000   THEN 1 ELSE 0 END) AS tranche_inf_100k,
                       SUM(CASE WHEN prix_cession BETWEEN 100000 AND 499999  THEN 1 ELSE 0 END) AS tranche_100k_500k,
                       SUM(CASE WHEN prix_cession BETWEEN 500000 AND 1999999 THEN 1 ELSE 0 END) AS tranche_500k_2m,
                       SUM(CASE WHEN prix_cession >= 2000000 THEN 1 ELSE 0 END) AS tranche_sup_2m
                   FROM bodacc_scan WHERE scan_year = ? AND type_annonce = 'cession_fonds' AND prix_cession > 0";
            $volumeReel = DB::selectOne($vrSql, $allYears ? [] : [$year]);

            // ── 4b. Top 5 secteurs par valeur médiane ────────────────────────
            $valeurQuery = DB::table('bodacc_scan')
                ->join('companies', 'bodacc_scan.siren', '=', 'companies.siren')
                ->join('company_valuations', 'companies.id', '=', 'company_valuations.company_id')
                ->where('bodacc_scan.type_annonce', 'cession_fonds')
                ->whereNotIn('bodacc_scan.sous_type', ['rectificatif', 'annulation'])
                ->where('companies.is_target', true)
                ->selectRaw(
                    $this->familleSqlJoinNoDot . ' AS famille,
                    SUM(company_valuations.valuation_min)    AS valeur_min,
                    SUM(company_valuations.valuation_median) AS valeur_median,
                    SUM(company_valuations.valuation_max)    AS valeur_max,
                    COUNT(*)                                 AS nb_entreprises'
                )
                ->groupBy('famille')
                ->orderByDesc('valeur_median')
                ->limit(5);
            if (!$allYears) {
                $valeurQuery->where('bodacc_scan.scan_year', $year);
            }
            $valeurParSecteur = $valeurQuery->get()->map(fn ($r) => [
                'famille'        => $r->famille,
                'valeur_min'     => (float) ($r->valeur_min     ?? 0),
                'valeur_median'  => (float) ($r->valeur_median  ?? 0),
                'valeur_max'     => (float) ($r->valeur_max     ?? 0),
                'nb_entreprises' => (int)   ($r->nb_entreprises ?? 0),
            ]);

            // ── 5. Top 10 secteurs par volume ────────────────────────────────
            $topQuery = BodaccScan::where('type_annonce', 'cession_fonds')
                ->whereNotIn('sous_type', ['rectificatif', 'annulation'])
                ->selectRaw($this->familleSqlNoDot . ' AS famille, COUNT(*) AS cnt')
                ->groupBy('famille')
                ->orderByDesc('cnt')
                ->limit(10);
            if (!$allYears) {
                $topQuery->where('scan_year', $year);
            }
            $topSecteurs = $topQuery->get()->map(fn ($r) => [
                'famille' => $r->famille,
                'count'   => (int) $r->cnt,
                'pct'     => $cessionsTotal > 0
                    ? round($r->cnt / $cessionsTotal * 100, 1)
                    : 0.0,
            ]);

            // ── 6. Évolutions (nulles pour toutes années confondues) ─────────
            $evolutionCessions   = (!$allYears && $cessionsPrevYear > 0)
                ? round(($cessionsTotal - $cessionsPrevYear) / $cessionsPrevYear * 100, 1)
                : null;
            $evolutionProcedures = (!$allYears && $proceduresPrevYear > 0)
                ? round(($proceduresTotal - $proceduresPrevYear) / $proceduresPrevYear * 100, 1)
                : null;

            return [
                'year'                  => $year,
                'cessions_total'        => $cessionsTotal,
                'cessions_prev_year'    => $cessionsPrevYear,
                'procedures_total'      => $proceduresTotal,
                'procedures_prev_year'  => $proceduresPrevYear,
                'intersection_count'    => $intersectionCount,
                'valeur_marche_min'     => (float) ($combined->valeur_min    ?? 0),
                'valeur_marche_median'  => (float) ($combined->valeur_median ?? 0),
                'valeur_marche_max'     => (float) ($combined->valeur_max    ?? 0),
                'nb_valorisees'         => $nbValorisees,
                'taux_couverture'       => $tauxCouverture,
                'volume_reel'           => (float) ($volumeReel->volume_total ?? 0),
                'volume_reel_nb'        => (int)   ($volumeReel->nb_avec_prix ?? 0),
                'prix_moyen_reel'       => (float) ($volumeReel->prix_moyen   ?? 0),
                'tranches_prix'         => [
                    'inf_100k'   => (int) ($volumeReel->tranche_inf_100k   ?? 0),
                    '100k_500k'  => (int) ($volumeReel->tranche_100k_500k  ?? 0),
                    '500k_2m'    => (int) ($volumeReel->tranche_500k_2m    ?? 0),
                    'sup_2m'     => (int) ($volumeReel->tranche_sup_2m     ?? 0),
                ],
                'disclaimer'            => $allYears
                    ? "Basé sur {$nbValorisees} entreprises valorisées sur {$intersectionCount} détectées en intersection (toutes années confondues). Les cessions amiables non publiées ne sont pas incluses."
                    : "Basé sur {$nbValorisees} entreprises valorisées sur {$intersectionCount} détectées en intersection. Les cessions amiables non publiées ne sont pas incluses.",
                'valeur_par_secteur'    => $valeurParSecteur,
                'top_secteurs'          => $topSecteurs,
                'evolution_cessions'    => $evolutionCessions,
                'evolution_procedures'  => $evolutionProcedures,
            ];
        });
    }

    /**
     * Carte de la page Synthèse — délègue à getCarte(['year'=>…]) mais ajoute un
     * Cache::remember (getCarte est non caché et coûte ~12 s pour year=0 — full scan
     * cession_fonds + CASE WHEN famille non-indexable). Réchauffé par cessions:warm-marche.
     */
    public function getSyntheseCarte(int $year): Collection
    {
        return Cache::remember("module_cessions_synthese_carte.v1.{$year}", self::MARCHE_CACHE_TTL,
            fn () => $this->getCarte(['year' => $year]));
    }

    // ── Comparaison ────────────────────────────────────────────────────────

    /** Années disponibles dans bodacc_scan pour les cessions (cache léger). */
    public function getComparaisonAvailableYears(): array
    {
        return Cache::remember('module_cessions_comparaison_years.v1', self::MARCHE_CACHE_TTL, fn () =>
            BodaccScan::where('type_annonce', 'cession_fonds')
                ->distinct()
                ->orderByDesc('scan_year')
                ->pluck('scan_year')
                ->map(fn ($y) => (int) $y)
                ->values()
                ->all()
        );
    }

    /**
     * Vue globale (toutes années) de la page Comparaison — indépendante de la paire
     * year_a/year_b sélectionnée → cache propre (réutilisé pour toute paire).
     */
    public function getComparaisonAllYearsData(array $availableYears): array
    {
        return Cache::remember('module_cessions_comparaison_allyears.v1', self::MARCHE_CACHE_TTL, fn () => [
            'all_years_kpis'    => $this->computeAllYearsKpis($availableYears),
            'all_years_mensuel' => $this->computeAllYearsMensuel($availableYears),
        ]);
    }

    /**
     * Vue comparaison d'une paire d'années (kpis + mensuel + secteurs) — caché par paire.
     * Lu par ComparaisonController::page() ET les endpoints JSON kpis()/mensuel()/secteurs().
     */
    public function getComparaisonPairData(int $yearA, int $yearB): array
    {
        return Cache::remember("module_cessions_comparaison_pair.v1.{$yearA}_{$yearB}", self::MARCHE_CACHE_TTL, fn () => [
            'kpis'             => $this->computeKpis($yearA, $yearB),
            'mensuel_compare'  => $this->computeMensuel($yearA, $yearB),
            'secteurs_compare' => $this->computeSecteurs($yearA, $yearB),
        ]);
    }

    /** KPIs de comparaison (déplacé depuis ComparaisonController::computeKpis). */
    private function computeKpis(int $yearA, int $yearB): array
    {
        $years = [$yearB, $yearA];

        $rows = BodaccScan::whereIn('scan_year', $years)
            ->where('type_annonce', 'cession_fonds')
            ->selectRaw('scan_year, COUNT(*) as total')
            ->groupBy('scan_year')
            ->get()
            ->keyBy('scan_year');

        $data = [];
        foreach ($years as $year) {
            $row   = $rows->get($year);
            $total = (int) ($row?->total ?? 0);
            $ref   = self::ALTARES_REF[$year] ?? null;

            $data[$year] = [
                'year'        => $year,
                'total'       => $total,
                'altares_ref' => $ref,
                'ecart_pct'   => ($ref && $total > 0)
                    ? round(abs($total - $ref) / $ref * 100, 1)
                    : null,
                'is_partial'  => $this->isPartialYear($year),
            ];
        }

        $n   = $data[$yearB]['total'];
        $n1  = $data[$yearA]['total'];
        $evo = ($n1 > 0) ? round(($n - $n1) / $n1 * 100, 1) : null;

        return [
            'years'        => $data,
            'evolution'    => $evo,
            'year_a'       => $yearA,
            'year_b'       => $yearB,
            'note_partiel' => ($data[$yearB]['is_partial'] || $data[$yearA]['is_partial'])
                ? 'Une ou plusieurs années sont partiellement scannées — les totaux sont provisoires.'
                : null,
        ];
    }

    /** Évolution mensuelle d'une paire (déplacé depuis ComparaisonController::computeMensuel). */
    private function computeMensuel(int $yearA, int $yearB): array
    {
        $years = [$yearA, $yearB];

        $rows = BodaccScan::whereIn('scan_year', $years)
            ->where('type_annonce', 'cession_fonds')
            ->selectRaw("scan_year, DATE_FORMAT(date_publication, '%m') AS mois, COUNT(*) AS count")
            ->groupBy('scan_year', DB::raw("DATE_FORMAT(date_publication, '%m')"))
            ->orderBy('mois')
            ->get();

        $pivot = [];
        foreach ($rows as $row) {
            $m = $row->mois;
            if (!isset($pivot[$m])) {
                $pivot[$m] = ['mois' => $m, $yearA => 0, $yearB => 0];
            }
            $pivot[$m][(int) $row->scan_year] = (int) $row->count;
        }

        for ($m = 1; $m <= 12; $m++) {
            $key = str_pad($m, 2, '0', STR_PAD_LEFT);
            if (!isset($pivot[$key])) {
                $pivot[$key] = ['mois' => $key, $yearA => 0, $yearB => 0];
            }
        }

        ksort($pivot);

        return array_values($pivot);
    }

    /** Comparaison sectorielle d'une paire (déplacé depuis ComparaisonController::computeSecteurs). */
    private function computeSecteurs(int $yearA, int $yearB): array
    {
        $years = [$yearA, $yearB];

        $rows = BodaccScan::whereIn('scan_year', $years)
            ->where('type_annonce', 'cession_fonds')
            ->selectRaw('scan_year, (' . $this->familleSqlNoDot . ') AS famille, COUNT(*) AS count')
            ->groupBy('scan_year', DB::raw('(' . $this->familleSqlNoDot . ')'))
            ->orderByDesc('count')
            ->get();

        $pivot = [];
        foreach ($rows as $row) {
            $f = $row->famille;
            if (!isset($pivot[$f])) {
                $pivot[$f] = ['famille' => $f, $yearA => 0, $yearB => 0];
            }
            $pivot[$f][(int) $row->scan_year] = (int) $row->count;
        }

        uasort($pivot, fn ($a, $b) => $b[$yearB] <=> $a[$yearB]);

        foreach ($pivot as &$row) {
            $row['variation'] = $row[$yearA] > 0
                ? round(($row[$yearB] - $row[$yearA]) / $row[$yearA] * 100, 1)
                : null;
        }
        unset($row);

        return array_values($pivot);
    }

    /** KPIs par année pour la vue globale (déplacé depuis ComparaisonController). */
    private function computeAllYearsKpis(array $availableYears): array
    {
        if (empty($availableYears)) {
            return [];
        }

        $rows = BodaccScan::whereIn('scan_year', $availableYears)
            ->where('type_annonce', 'cession_fonds')
            ->selectRaw('scan_year, COUNT(*) as total')
            ->groupBy('scan_year')
            ->get()
            ->keyBy('scan_year');

        $result = [];
        foreach ($availableYears as $year) {
            $row   = $rows->get($year);
            $total = (int) ($row?->total ?? 0);
            $ref   = self::ALTARES_REF[$year] ?? null;

            $result[] = [
                'year'        => $year,
                'total'       => $total,
                'ref_altares' => $ref,
                'ecart_pct'   => ($ref !== null && $ref > 0)
                    ? round(($total - $ref) / $ref * 100, 1)
                    : null,
                'is_partial'  => $this->isPartialYear($year),
            ];
        }

        usort($result, fn ($a, $b) => $a['year'] <=> $b['year']);

        return $result;
    }

    /** Évolution mensuelle toutes années (déplacé depuis ComparaisonController). */
    private function computeAllYearsMensuel(array $availableYears): array
    {
        if (empty($availableYears)) {
            return [];
        }

        $sortedYears = $availableYears;
        sort($sortedYears);

        $rows = BodaccScan::whereIn('scan_year', $sortedYears)
            ->where('type_annonce', 'cession_fonds')
            ->selectRaw("scan_year, DATE_FORMAT(date_publication, '%m') AS mois, COUNT(*) AS count")
            ->groupBy('scan_year', DB::raw("DATE_FORMAT(date_publication, '%m')"))
            ->orderBy('mois')
            ->get();

        $pivot = [];
        for ($m = 1; $m <= 12; $m++) {
            $key = str_pad($m, 2, '0', STR_PAD_LEFT);
            $pivot[$key] = ['mois' => $key];
            foreach ($sortedYears as $year) {
                $pivot[$key][$year] = 0;
            }
        }

        foreach ($rows as $row) {
            $m = $row->mois;
            if (isset($pivot[$m])) {
                $pivot[$m][(int) $row->scan_year] = (int) $row->count;
            }
        }

        return array_values($pivot);
    }

    /** Une année est partielle si < 12 mois scannés (déplacé depuis ComparaisonController). */
    private function isPartialYear(int $year): bool
    {
        $months = BodaccScan::where('scan_year', $year)
            ->where('type_annonce', 'cession_fonds')
            ->selectRaw("DATE_FORMAT(date_publication, '%Y-%m') AS ym")
            ->distinct()
            ->count();

        return $months < 12;
    }

    // =========================================================================
    // Helpers privés
    // =========================================================================

    /**
     * Construit la requête de base pour AnalyseSectorielle
     * (type_annonce = cession_fonds + filtres communs).
     */
    /**
     * Première année couverte par `bodacc_scan` (backfill historique avr 2026).
     * Les années valides vont de là jusqu'à l'année COURANTE — voir `scanYears()`.
     */
    public const FIRST_SCAN_YEAR = 2022;

    private function buildBaseQuery(array $filters, bool $withDept = true)
    {
        $year = (int) ($filters['year'] ?? 0);

        $query = BodaccScan::where('type_annonce', 'cession_fonds')
            ->whereNotIn('sous_type', ['rectificatif', 'annulation']);

        $this->applyMarketScope($query);

        if (in_array($year, self::scanYears())) {
            $query->where('scan_year', $year);
        } else {
            // year=0 = toutes années — whereIn pour garder l'index bodacc_scan_year_type_idx
            $query->whereIn('scan_year', self::scanYears());
        }

        if ($dateMin = ($filters['date_min'] ?? null)) {
            $query->where('date_publication', '>=', Carbon::createFromFormat('Y-m', $dateMin)->startOfMonth()->toDateString());
        }
        if ($dateMax = ($filters['date_max'] ?? null)) {
            $query->where('date_publication', '<=', Carbon::createFromFormat('Y-m', $dateMax)->endOfMonth()->toDateString());
        }

        $this->applyTypeActe($query, $filters['type_acte'] ?? null);

        if ($withDept && ($dept = ($filters['departement'] ?? null))) {
            $query->where('code_postal', 'LIKE', substr($dept, 0, 2) . '%');
        }

        if ($cessionType = ($filters['cession_type'] ?? null)) {
            $query->where('cession_type', $cessionType);
        }

        return $query;
    }

    /**
     * Colonne `categorie_vente` normalisée en utf8 pour les comparaisons LIKE.
     * La colonne est stockée en latin1 ; sans CONVERT, les `LIKE` sur libellés
     * accentués sont non déterministes. Tous les motifs utilisés ici sont ASCII.
     * Indexée par `bodacc_scan_categorie_vente_idx`.
     */
    private const CATEGORIE_VENTE_COL = 'CONVERT(categorie_vente USING utf8)';

    /**
     * Périmètre « marché » commun à TOUS les panneaux de la page Analyse Sectorielle.
     *
     * 1. Ne garde que les mutations à titre onéreux : les apports (fonds apporté au
     *    capital contre des parts) et les attributions (donation, partage successoral,
     *    licitation) ne sont pas des ventes — les inclure fausserait volumes ET prix.
     * 2. Déduplique les annonces republiées (cf. applyDedup).
     *
     * ⚠️ À appliquer sur les 3 panneaux qui reconstruisent leur propre requête
     * (getNafCodes / getAgeDistribution / getAgeDirigeants) autant que sur
     * buildBaseQuery — sans ça les panneaux d'une même page se contredisent.
     */
    private function applyMarketScope($query): void
    {
        $query->whereRaw(
            '(' . self::CATEGORIE_VENTE_COL . " NOT LIKE 'Apport%'"
            . ' AND ' . self::CATEGORIE_VENTE_COL . " NOT LIKE 'Attribution%'"
            . ' OR categorie_vente IS NULL)',
        );

        $this->applyDedup($query);
    }

    /**
     * Classement du type d'acte sur la colonne STRUCTURÉE `categorie_vente`.
     *
     * ⚠️ Remplace l'ancien `LIKE '%pport%'` sur le JSON brut `bodacc_raw.fields.acte`,
     * qui était faux : il capturait la catégorie fourre-tout « Autre achat, apport,
     * attribution » ET toute mention d'« apport » dans le texte libre des annonces
     * d'achat → 78 286 lignes classées « apport » pour ~1 256 apports réels, et
     * symétriquement ~77 000 vraies ventes exclues du filtre « vente » (défini par
     * exclusion). Mesuré sur 2025 : filtre « vente » 23 979 → 29 576 (+23 %).
     *
     * `indetermine` = « Autre achat, apport, attribution » : la source ne tranche pas
     * (13 619 lignes en 2025). Les ranger en « vente » serait faux, les masquer serait
     * malhonnête → catégorie explicite.
     */
    private function applyTypeActe($query, ?string $typeActe): void
    {
        $col = self::CATEGORIE_VENTE_COL;

        if ($typeActe === 'location_gerance') {
            $query->whereRaw("{$col} LIKE '%locataire%'");
        } elseif ($typeActe === 'indetermine') {
            $query->whereRaw("({$col} LIKE 'Autre achat%' OR categorie_vente IS NULL)");
        } elseif ($typeActe === 'vente') {
            $query->whereRaw("{$col} LIKE '%chat%'")
                  ->whereRaw("{$col} NOT LIKE 'Autre achat%'")
                  ->whereRaw("{$col} NOT LIKE '%locataire%'");
        }
    }

    /**
     * Déduplication des annonces republiées.
     *
     * Une même opération peut être publiée deux fois au BODACC : une « insertion
     * provisoire », puis une insertion définitive (parfois l'année suivante — ex.
     * SIREN 007280373 publié le 2022-10-02 puis le 2023-01-20, même prix 200 000 €).
     * Sans dédoublonnage, ces annonces gonflent les volumes de ~7 % et polluent la
     * comparaison annuelle.
     *
     * Règle : pour un couple (siren, prix_cession) avec un prix renseigné, on ne garde
     * que la PREMIÈRE occurrence (MIN(id)) — l'opération est comptée dans l'année de
     * sa première publication. Les lignes sans prix (NULL ou 0) ne sont jamais
     * dédupliquées : rien ne permet de distinguer un doublon d'une opération distincte.
     *
     * Implémentation : LEFT JOIN sur table dérivée (PATTERNS.md §6 Technique 2) plutôt
     * qu'un `whereExists` corrélé. Colonnes de la dérivée aliasées (`d_siren`, `d_prix`)
     * pour ne créer aucune ambiguïté avec les colonnes de `bodacc_scan` référencées
     * sans qualificateur par les appelants (`prix_cession`, `code_naf`, `code_postal`…).
     * Pas de fan-out possible : la dérivée groupe sur (siren, prix_cession).
     */
    private function applyDedup($query): void
    {
        $query->leftJoinSub(
            DB::table('bodacc_scan')
                ->selectRaw('siren AS d_siren, prix_cession AS d_prix, MIN(id) AS keep_id')
                ->where('type_annonce', 'cession_fonds')
                ->whereNotIn('sous_type', ['rectificatif', 'annulation'])
                ->where('prix_cession', '>', 0)
                ->groupBy('siren', 'prix_cession'),
            'dedup',
            fn ($join) => $join->on('dedup.d_siren', '=', 'bodacc_scan.siren')
                               ->on('dedup.d_prix', '=', 'bodacc_scan.prix_cession'),
        )->whereRaw(
            '(bodacc_scan.prix_cession IS NULL'
            . ' OR bodacc_scan.prix_cession = 0'
            . ' OR bodacc_scan.id = dedup.keep_id)',
        );
    }
    /**
     * Construit les deux sous-requêtes BODACC et RCS selon les filtres.
     * Retourne [bodaccQuery|null, rcsQuery|null].
     */
    public function buildFilteredQuery(Request $request): array
    {
        $year      = in_array((int) $request->get('scan_year', 2025), self::selectableYears(), true)
            ? (int) $request->get('scan_year', 2025)
            : 2025;
        $types     = (array) $request->input('type_annonce', []);
        $sousTypes = (array) $request->input('sous_type', []);
        $search    = trim((string) $request->get('search', ''));
        if ($search !== '') {
            $search = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
        }
        $dateMin  = $request->get('date_min');
        $dateMax  = $request->get('date_max');
        $cp       = $request->get('code_postal');
        $naf      = $request->get('code_naf');
        $effectif = $request->get('tranche_effectif');
        $hasInpi  = filter_var($request->get('has_inpi', false), FILTER_VALIDATE_BOOLEAN);
        $prixMin  = $request->get('prix_min') !== null ? (int) $request->get('prix_min') : null;
        $prixMax  = $request->get('prix_max') !== null ? (int) $request->get('prix_max') : null;

        $cessionType   = $request->get('cession_type');
        if (!in_array($cessionType, ['judiciaire', 'amiable'], true)) {
            $cessionType = null;
        }

        $hasRcsType    = in_array('rcs', $types, true);
        $hasBodacTypes = !empty(array_diff($types, ['rcs']));
        $typesFiltered = !empty($types);

        $includeBodacc = !$typesFiltered || $hasBodacTypes;
        // RCS disponible uniquement pour 2025 ; inclus aussi sur "toutes années" (year=0)
        $includeRcs    = ($year === 0 || $year === 2025) && (!$typesFiltered || $hasRcsType);

        if (!empty($cp) || !empty($naf) || !empty($effectif) || !empty($sousTypes) || $hasInpi) {
            $includeRcs = false;
        }

        $bodaccQuery = null;
        $rcsQuery    = null;

        // ─── BODACC query ──────────────────────────────────────────────────────
        if ($includeBodacc) {
            $bodaccQuery = DB::table('bodacc_scan')
                ->select([
                    'siren',
                    DB::raw("COALESCE(
                        NULLIF(TRIM(raison_sociale), ''),
                        JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.denomination')),
                        JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.nomprenom')),
                        JSON_UNQUOTE(JSON_EXTRACT(sirene_raw, '$.uniteLegale.periodesUniteLegale[0].denominationUniteLegale')),
                        JSON_UNQUOTE(JSON_EXTRACT(sirene_raw, '$.uniteLegale.periodesUniteLegale[0].nomUniteLegale'))
                    ) AS raison_sociale"),
                    DB::raw('type_annonce AS type_signal'),
                    DB::raw("COALESCE(
                        NULLIF(TRIM(sous_type), ''),
                        JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.typeavis'))
                    ) AS sous_type"),
                    DB::raw('date_publication AS date_signal'),
                    DB::raw("COALESCE(
                        NULLIF(TRIM(code_naf), ''),
                        JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.activiteprincipaleetablissement')),
                        JSON_UNQUOTE(JSON_EXTRACT(sirene_raw, '$.uniteLegale.periodesUniteLegale[0].activitePrincipaleUniteLegale'))
                    ) AS code_naf"),
                    DB::raw("COALESCE(
                        NULLIF(TRIM(tranche_effectif), ''),
                        JSON_UNQUOTE(JSON_EXTRACT(sirene_raw, '$.uniteLegale.trancheEffectifsUniteLegale'))
                    ) AS tranche_effectif"),
                    'code_postal',
                    'forme_juridique',
                    DB::raw('CASE WHEN enriched_at IS NOT NULL THEN 1 ELSE 0 END AS is_enriched'),
                    DB::raw("'BODACC' AS source"),
                    'cession_type',
                    'capital_social',
                    'nom_dirigeant',
                    'fonction_dirigeant',
                    'date_naissance_dirigeant',
                    'nb_etablissements',
                    DB::raw('COALESCE(inpi_has_bilans_pdf, 0) AS inpi_has_bilans_pdf'),
                    DB::raw('CASE WHEN inpi_enriched_at IS NOT NULL THEN 1 ELSE 0 END AS is_inpi_enriched'),
                    'prix_cession',
                    'siren_acheteur',
                    'nom_acheteur',
                    'date_creation_entreprise',
                    'categorie_vente',
                ]);

            // year=0 → toutes les années confondues (full scan, aucun filtre scan_year)
            if ($year > 0) {
                $bodaccQuery->where('scan_year', $year);
            }

            if ($hasBodacTypes) {
                $bodaccQuery->whereIn('type_annonce', array_values(array_diff($types, ['rcs'])));
            }
            if (!empty($sousTypes)) {
                $bodaccQuery->whereIn('sous_type', $sousTypes);
            }
            if ($search !== '') {
                $bodaccQuery->where(function ($q) use ($search) {
                    $q->where('raison_sociale', 'LIKE', "%{$search}%")
                      ->orWhere('siren', 'LIKE', "%{$search}%");
                });
            }
            if ($dateMin) {
                $bodaccQuery->where('date_publication', '>=', $dateMin . '-01');
            }
            if ($dateMax) {
                $bodaccQuery->where('date_publication', '<=', Carbon::parse($dateMax . '-01')->endOfMonth()->toDateString());
            }
            if ($cp) {
                $bodaccQuery->where('code_postal', 'LIKE', substr($cp, 0, 2) . '%');
            }
            if ($naf) {
                $bodaccQuery->where('code_naf', 'LIKE', '%' . $naf . '%');
            }
            if ($effectif) {
                $bodaccQuery->where('tranche_effectif', $effectif);
            }
            if ($hasInpi) {
                $bodaccQuery->whereNotNull('inpi_enriched_at');
            }
            if ($cessionType) {
                $bodaccQuery->where('cession_type', $cessionType);
            }
            if ($prixMin !== null) {
                $bodaccQuery->where('prix_cession', '>=', $prixMin);
            }
            if ($prixMax !== null) {
                $bodaccQuery->where('prix_cession', '<=', $prixMax);
            }
        }

        // ─── RCS query (2025 uniquement) ────────────────────────────────────────
        if ($includeRcs) {
            $rcsQuery = DB::table('rcs_changes_2025')
                ->select([
                    'siren',
                    'raison_sociale',
                    DB::raw('type_changement AS type_signal'),
                    DB::raw('NULL AS sous_type'),
                    DB::raw('date_changement AS date_signal'),
                    DB::raw('NULL AS code_naf'),
                    DB::raw('NULL AS tranche_effectif'),
                    DB::raw('NULL AS code_postal'),
                    DB::raw('NULL AS forme_juridique'),
                    DB::raw('0 AS is_enriched'),
                    DB::raw("'DataInfogreffe' AS source"),
                    DB::raw('NULL AS cession_type'),
                    DB::raw('NULL AS capital_social'),
                    DB::raw('NULL AS nom_dirigeant'),
                    DB::raw('NULL AS fonction_dirigeant'),
                    DB::raw('NULL AS date_naissance_dirigeant'),
                    DB::raw('NULL AS nb_etablissements'),
                    DB::raw('0 AS inpi_has_bilans_pdf'),
                    DB::raw('0 AS is_inpi_enriched'),
                    DB::raw('NULL AS prix_cession'),
                    DB::raw('NULL AS siren_acheteur'),
                    DB::raw('NULL AS nom_acheteur'),
                    DB::raw('NULL AS date_creation_entreprise'),
                    DB::raw('NULL AS categorie_vente'),
                ]);

            if ($search !== '') {
                $rcsQuery->where(function ($q) use ($search) {
                    $q->where('raison_sociale', 'LIKE', "%{$search}%")
                      ->orWhere('siren', 'LIKE', "%{$search}%");
                });
            }
            if ($dateMin) {
                $rcsQuery->where('date_changement', '>=', $dateMin . '-01');
            }
            if ($dateMax) {
                $rcsQuery->where('date_changement', '<=', Carbon::parse($dateMax . '-01')->endOfMonth()->toDateString());
            }
        }

        return [$bodaccQuery, $rcsQuery];
    }

    /**
     * Enrichit une collection de lignes avec les données d'opportunité M&A.
     * Une seule requête pour tous les SIRENs de la collection.
     */
    public function attachOpportunityData(Collection $rows): Collection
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

    /**
     * Enrichit une collection de rows avec les dernières données financières
     * disponibles par company_id (CA, résultat, total bilan, capitaux propres).
     * Requiert que attachOpportunityData() ait été appelé avant (pour company_id).
     */
    /**
     * Enrichit une collection de rows avec les dernières données financières
     * disponibles par SIREN (CA, résultat, année). Lookup direct SIREN → companies
     * sans filtre is_target pour couvrir toutes les cessions, pas seulement les cibles M&A.
     */
    public function attachFinancialData(Collection $rows): Collection
    {
        $sirens = $rows->pluck('siren')->filter()->unique()->values()->toArray();

        if (empty($sirens)) {
            return $rows->map(function ($row) {
                $row->latest_revenue     = null;
                $row->latest_profit      = null;
                $row->latest_fiscal_year = null;
                return $row;
            });
        }

        // SIREN → company_id sans filtre is_target (couvre toutes les entreprises)
        $sirenToCompanyId = DB::table('companies')
            ->whereNull('deleted_at')
            ->whereIn('siren', $sirens)
            ->pluck('id', 'siren');

        $companyIds = $sirenToCompanyId->values()->filter()->unique()->toArray();

        if (empty($companyIds)) {
            return $rows->map(function ($row) {
                $row->latest_revenue     = null;
                $row->latest_profit      = null;
                $row->latest_fiscal_year = null;
                return $row;
            });
        }

        $financialMap = DB::table('financial_data as fd')
            ->joinSub(
                DB::table('financial_data')
                    ->selectRaw('company_id, MAX(fiscal_year) as max_year')
                    ->whereIn('company_id', $companyIds)
                    ->groupBy('company_id'),
                'latest',
                fn ($join) => $join->on('fd.company_id', '=', 'latest.company_id')
                                   ->on('fd.fiscal_year', '=', 'latest.max_year')
            )
            ->whereIn('fd.company_id', $companyIds)
            ->select(['fd.company_id', 'fd.revenue', 'fd.profit', 'fd.fiscal_year'])
            ->get()
            ->keyBy('company_id');

        return $rows->map(function ($row) use ($sirenToCompanyId, $financialMap) {
            $companyId = $sirenToCompanyId[$row->siren] ?? null;
            $fd = $companyId ? ($financialMap[$companyId] ?? null) : null;
            $row->latest_revenue     = $fd?->revenue;
            $row->latest_profit      = $fd?->profit;
            $row->latest_fiscal_year = $fd?->fiscal_year;
            return $row;
        });
    }

    // =========================================================================
    // Signaux pré-cession par SIREN (fiche détail)
    // =========================================================================

    /**
     * Retourne les signaux pré-cession pour un SIREN donné :
     * modifications BODACC + changements RCS dans les 24 mois avant la cession.
     *
     * @return array{bodacc: array, rcs: array, total: int, par_type: array}
     */
    public function getSignauxParSiren(string $siren, ?string $cessionDate): array
    {
        $dateRef    = $cessionDate ? Carbon::parse($cessionDate) : Carbon::now();
        $lookback   = $dateRef->copy()->subMonths(24)->toDateString();
        $dateRefStr = $dateRef->toDateString();

        // ── Modifications BODACC ──────────────────────────────────────────────
        $bodaccRows = DB::table('bodacc_scan')
            ->where('siren', $siren)
            ->where('type_annonce', 'modification')
            ->where('date_publication', '>=', $lookback)
            ->where('date_publication', '<=', $dateRefStr)
            ->orderByDesc('date_publication')
            ->select([
                'date_publication',
                'sous_type',
                'numero_annonce',
                DB::raw("JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.modificationsgenerales')) AS modif_generales"),
            ])
            ->get();

        $bodacc = $bodaccRows->map(function ($row) use ($dateRef) {
            $label = $this->classifierModifBodacc($row->sous_type, $row->modif_generales ?? '');
            $date  = $row->date_publication;
            $mois  = $date ? (int) Carbon::parse($date)->diffInMonths($dateRef) : null;
            return [
                'source'         => 'bodacc',
                'date'           => $date,
                'mois_avant'     => $mois,
                'type'           => $label['type'],
                'label'          => $label['label'],
                'couleur'        => $label['couleur'],
                'numero_annonce' => $row->numero_annonce,
                'detail'         => $row->modif_generales ?: null,
            ];
        })->values()->all();

        // ── Changements RCS ───────────────────────────────────────────────────
        $rcsRows = DB::table('rcs_changes_2025')
            ->where('siren', $siren)
            ->where('date_changement', '>=', $lookback)
            ->where('date_changement', '<=', $dateRefStr)
            ->orderByDesc('date_changement')
            ->get(['type_changement', 'ancien_dirigeant', 'nouveau_dirigeant', 'date_changement', 'greffe']);

        $rcs = $rcsRows->map(function ($row) use ($dateRef) {
            $label = $this->classifierChangementRcs($row->type_changement ?? '');
            $date  = $row->date_changement;
            $mois  = $date ? (int) Carbon::parse($date)->diffInMonths($dateRef) : null;
            return [
                'source'            => 'rcs',
                'date'              => $date,
                'mois_avant'        => $mois,
                'type'              => $label['type'],
                'label'             => $label['label'],
                'couleur'           => $label['couleur'],
                'type_changement'   => $row->type_changement,
                'ancien_dirigeant'  => $row->ancien_dirigeant,
                'nouveau_dirigeant' => $row->nouveau_dirigeant,
                'greffe'            => $row->greffe,
            ];
        })->values()->all();

        // ── Comptage par type ─────────────────────────────────────────────────
        $tous    = array_merge($bodacc, $rcs);
        $parType = collect($tous)
            ->groupBy('type')
            ->map(fn ($g) => [
                'label'   => $g->first()['label'],
                'couleur' => $g->first()['couleur'],
                'count'   => $g->count(),
            ])
            ->values()
            ->all();

        return [
            'bodacc'   => $bodacc,
            'rcs'      => $rcs,
            'total'    => count($tous),
            'par_type' => $parType,
        ];
    }

    public static function classifierModifBodacc(?string $sousType, string $modifGenerales): array
    {
        $text = mb_strtolower(($sousType ?? '') . ' ' . $modifGenerales);

        if (str_contains($text, 'dirigeant') || str_contains($text, 'administrat') || str_contains($text, 'gérant')) {
            return ['type' => 'direction', 'label' => 'Changement de direction',  'couleur' => 'blue'];
        }
        if (str_contains($text, 'capital')) {
            return ['type' => 'capital',   'label' => 'Modification du capital',  'couleur' => 'yellow'];
        }
        if (str_contains($text, 'siège') || str_contains($text, 'siege')) {
            return ['type' => 'siege',     'label' => 'Changement de siège',      'couleur' => 'orange'];
        }
        if (str_contains($text, 'activit')) {
            return ['type' => 'activite',  'label' => "Changement d'activité",    'couleur' => 'purple'];
        }
        if (str_contains($text, 'statut')) {
            return ['type' => 'statuts',   'label' => 'Modification des statuts', 'couleur' => 'gray'];
        }
        return             ['type' => 'autre',    'label' => 'Modification générale',   'couleur' => 'gray'];
    }

    public static function classifierChangementRcs(string $typeChangement): array
    {
        $text = mb_strtolower($typeChangement);

        if (str_contains($text, 'dirigeant') || str_contains($text, 'gérant') || str_contains($text, 'président') || str_contains($text, 'directeur')) {
            return ['type' => 'direction', 'label' => 'Changement de direction',  'couleur' => 'blue'];
        }
        if (str_contains($text, 'capital')) {
            return ['type' => 'capital',   'label' => 'Modification du capital',  'couleur' => 'yellow'];
        }
        if (str_contains($text, 'siège') || str_contains($text, 'siege') || str_contains($text, 'adresse')) {
            return ['type' => 'siege',     'label' => 'Changement de siège',      'couleur' => 'orange'];
        }
        if (str_contains($text, 'activit') || str_contains($text, 'objet')) {
            return ['type' => 'activite',  'label' => "Changement d'activité",    'couleur' => 'purple'];
        }
        return             ['type' => 'autre',    'label' => $typeChangement ?: 'Modification RCS', 'couleur' => 'gray'];
    }
}
