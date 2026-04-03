<?php

namespace App\Http\Controllers\ModuleCessions;

use App\Http\Controllers\Controller;
use App\Models\BodaccScan;
use App\Services\NafService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Endpoints d'analyse sectorielle des cessions BODACC.
 * Supporte les années 2024 et 2025 via le paramètre ?year=.
 * Périmètre par défaut : sous_type NOT IN ('rectificatif', 'annulation').
 *
 * Les expressions SQL CASE WHEN sont générées dynamiquement par NafService::buildFamilleSQL()
 * depuis config/naf.php — source de vérité unique.
 */
class AnalyseSectorielleController extends Controller
{
    // SQL CASE WHEN générés depuis config/naf.php via NafService (voir __construct)
    private string $familleSql;         // pour bodacc_scan.code_naf  (sans point)
    private string $companyFamilleSql;  // pour companies.naf_code    (avec point)

    public function __construct(private NafService $nafService)
    {
        $this->familleSql        = $nafService->buildFamilleSQL('code_naf',  withDot: false);
        $this->companyFamilleSql = $nafService->buildFamilleSQL('naf_code',  withDot: true);
    }

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Top secteurs avec variation vs mois précédent.
     *
     * GET /api/module-cessions/analyse/secteurs
     * Params : perimetre (altares|large), date_min, date_max, departement
     */
    public function secteurs(Request $request): JsonResponse
    {
        $this->validateFilters($request);
        $base = $this->baseQuery($request);

        $total = (clone $base)->count();
        if ($total === 0) {
            return response()->json([]);
        }

        // ── Agrégat principal ─────────────────────────────────────────────
        $rows = (clone $base)
            ->selectRaw($this->familleSql . " AS famille, COUNT(*) AS cnt,
                SUM(CASE WHEN inpi_enriched_at IS NOT NULL THEN 1 ELSE 0 END) AS inpi_cnt,
                ROUND(AVG(CASE WHEN capital_social > 0 THEN capital_social END)) AS capital_moyen")
            ->groupBy('famille')
            ->orderByDesc('cnt')
            ->get();

        // ── Top département par famille (sous-requête PHP) ─────────────────
        $deptByFamille = (clone $base)
            ->whereNotNull('code_postal')
            ->where('code_postal', '!=', '')
            ->selectRaw($this->familleSql . " AS famille, LEFT(code_postal,2) AS dept, COUNT(*) AS cnt")
            ->groupBy('famille', 'dept')
            ->orderByDesc('cnt')
            ->get()
            ->groupBy('famille')
            ->map(fn ($g) => $g->first()->dept);

        // ── Variation mensuelle (2 derniers mois avec données) ────────────
        $year = in_array((int) $request->get('year', 2025), [2024, 2025]) ? (int) $request->get('year', 2025) : 2025;
        $lastMonths = DB::table('bodacc_scan')->where('scan_year', $year)
            ->where('type_annonce', 'cession_fonds')
            ->whereNotNull('date_publication')
            ->selectRaw('YEAR(date_publication) AS annee, MONTH(date_publication) AS mois')
            ->groupBy('annee', 'mois')
            ->orderByDesc('annee')->orderByDesc('mois')
            ->limit(2)
            ->get()
            ->map(fn ($r) => (int) $r->mois)
            ->values();

        $variationMap = [];
        if ($lastMonths->count() === 2) {
            [$curMois, $prevMois] = [$lastMonths[0], $lastMonths[1]];

            $monthData = (clone $base)
                ->whereIn(DB::raw('MONTH(date_publication)'), [$curMois, $prevMois])
                ->selectRaw($this->familleSql . ' AS famille, MONTH(date_publication) AS mois, COUNT(*) AS cnt')
                ->groupBy('famille', 'mois')
                ->get()
                ->groupBy('famille');

            foreach ($monthData as $famille => $months) {
                $cur  = $months->firstWhere('mois', $curMois)?->cnt  ?? 0;
                $prev = $months->firstWhere('mois', $prevMois)?->cnt ?? 0;
                $variationMap[$famille] = $prev > 0
                    ? round(($cur - $prev) / $prev * 100, 1)
                    : null;
            }
        }

        // ── Données Module Reprise croisées par famille NAF ──────────────────
        $repriseData = DB::table('companies')
            ->leftJoin('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
            ->whereNull('companies.deleted_at')
            ->where('companies.is_target', true)
            ->selectRaw($this->companyFamilleSql . ' AS famille, COUNT(*) AS reprise_count, ROUND(AVG(opportunity_scores.score), 1) AS avg_score')
            ->groupBy('famille')
            ->get()
            ->keyBy('famille');

        $result = $rows->map(fn ($r) => [
            'famille'               => $r->famille,
            'count'                 => (int) $r->cnt,
            'pct'                   => round($r->cnt / $total * 100, 1),
            'top_departement'       => $deptByFamille[$r->famille] ?? null,
            'variation_mensuelle'   => $variationMap[$r->famille] ?? null,
            'inpi_pct'              => $r->cnt > 0 ? round((int) $r->inpi_cnt / $r->cnt * 100, 1) : 0.0,
            'capital_moyen'         => $r->capital_moyen !== null ? (int) $r->capital_moyen : null,
            'reprise_count'         => (int) ($repriseData[$r->famille]?->reprise_count ?? 0),
            'reprise_avg_score'     => isset($repriseData[$r->famille]?->avg_score)
                                        ? (float) $repriseData[$r->famille]->avg_score
                                        : null,
            'reprise_sector_filter' => $this->nafService->familleToNafFilter($r->famille),
        ]);

        return response()->json($result);
    }

    /**
     * Évolution mensuelle par famille.
     *
     * GET /api/module-cessions/analyse/mensuel
     * Params : perimetre, familles[] (optionnel)
     */
    public function mensuel(Request $request): JsonResponse
    {
        $this->validateFilters($request, ['familles' => ['array', 'max:100']]);
        $base = $this->baseQuery($request, withDept: false);

        $familles = (array) $request->input('familles', []);

        $query = (clone $base)
            ->selectRaw($this->familleSql . ' AS famille, MONTH(date_publication) AS mois, COUNT(*) AS cnt')
            ->whereNotNull('date_publication')
            ->groupBy('famille', 'mois')
            ->orderBy('mois')
            ->orderByDesc('cnt');

        $raw = $query->get();

        if (!empty($familles)) {
            $raw = $raw->filter(fn ($r) => in_array($r->famille, $familles, true))->values();
        }

        // Garantit les 12 mois (0 si absent) pour chaque famille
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

        return response()->json($result);
    }

    /**
     * Données par département pour la carte de chaleur.
     *
     * GET /api/module-cessions/analyse/carte
     * Params : perimetre, famille (optionnel)
     */
    public function carte(Request $request): JsonResponse
    {
        $this->validateFilters($request);
        $base = $this->baseQuery($request, withDept: false);

        $familleFilter = $request->get('famille');
        if ($familleFilter) {
            $base->whereRaw($this->familleSql . ' = ?', [$familleFilter]);
        }

        // Count by department
        $counts = (clone $base)
            ->whereNotNull('code_postal')
            ->where('code_postal', '!=', '')
            ->selectRaw("LEFT(code_postal, 2) AS dept, COUNT(*) AS cnt")
            ->groupBy('dept')
            ->orderByDesc('cnt')
            ->pluck('cnt', 'dept');

        // Top famille per department
        $topFamilles = (clone $base)
            ->whereNotNull('code_postal')
            ->where('code_postal', '!=', '')
            ->selectRaw("LEFT(code_postal, 2) AS dept, " . $this->familleSql . " AS famille, COUNT(*) AS cnt")
            ->groupBy('dept', 'famille')
            ->orderByDesc('cnt')
            ->get()
            ->groupBy('dept')
            ->map(fn ($g) => $g->first()->famille);

        $result = $counts->map(fn ($cnt, $dept) => [
            'departement'  => $dept,
            'count'        => (int) $cnt,
            'top_famille'  => $topFamilles[$dept] ?? null,
        ])->values();

        return response()->json($result);
    }

    /**
     * Distribution par code NAF individuel (sous-classe 5 caractères).
     * Permet le drilldown depuis une famille vers ses codes précis.
     *
     * GET /api/module-cessions/analyse/naf-codes
     * Params : year, famille (optionnel), top (défaut 30)
     */
    public function nafCodes(Request $request): JsonResponse
    {
        $this->validateFilters($request, ['top' => ['integer', 'min:5', 'max:100']]);
        $year    = in_array((int) $request->get('year', 2025), [2024, 2025]) ? (int) $request->get('year', 2025) : 2025;
        $famille = $request->get('famille');
        $top     = min(100, max(5, (int) $request->get('top', 30)));

        $cacheKey = "naf_codes_{$year}_" . md5((string) $famille) . "_{$top}";

        $result = \Illuminate\Support\Facades\Cache::remember($cacheKey, 1800, function () use ($year, $famille, $top) {
            $query = BodaccScan::where('scan_year', $year)
                ->where('type_annonce', 'cession_fonds')
                ->whereNotIn('sous_type', ['rectificatif', 'annulation'])
                ->whereNotNull('code_naf')
                ->where('code_naf', '!=', '');

            if ($famille) {
                $query->whereRaw($this->familleSql . ' = ?', [$famille]);
            }

            // Calculer le total global AVANT la limite pour que pct représente
            // la part dans l'ensemble des cessions (et non seulement dans le top N)
            $totalQuery = clone $query;
            $total      = $totalQuery->count();

            $rows = $query
                ->selectRaw('code_naf, COUNT(*) as cnt')
                ->groupBy('code_naf')
                ->orderByDesc('cnt')
                ->limit($top)
                ->get();

            return $rows->map(fn ($r) => [
                'code'    => $r->code_naf,
                'label'   => $this->nafService->getLibelle($r->code_naf),
                'famille' => $this->nafService->famille($r->code_naf),
                'count'   => (int) $r->cnt,
                'pct'     => $total > 0 ? round($r->cnt / $total * 100, 1) : 0.0,
            ])->values();
        });

        return response()->json($result);
    }

    /**
     * Distribution de l'âge des entreprises au moment de la cession.
     *
     * Utilise dateCreationUniteLegale depuis sirene_raw (100% de couverture).
     * Regroupe en tranches de 5 ans pour un histogramme.
     *
     * GET /api/module-cessions/analyse/age-distribution
     * Params : year (2024|2025), famille (optionnel)
     */
    public function ageDistribution(Request $request): JsonResponse
    {
        $this->validateFilters($request);
        $year    = in_array((int) $request->get('year', 2025), [2024, 2025]) ? (int) $request->get('year', 2025) : 2025;
        $famille = $request->get('famille', '');

        $cacheKey = "age_distribution_{$year}_" . md5((string) $famille);

        $result = \Illuminate\Support\Facades\Cache::remember($cacheKey, 1800, function () use ($year, $famille) {
            $query = BodaccScan::where('scan_year', $year)
                ->where('type_annonce', 'cession_fonds')
                ->whereNotIn('sous_type', ['rectificatif', 'annulation'])
                ->whereNotNull('date_publication')
                ->whereRaw("JSON_EXTRACT(sirene_raw, '$.uniteLegale.dateCreationUniteLegale') IS NOT NULL")
                ->selectRaw("
                    FLOOR(
                        DATEDIFF(date_publication, STR_TO_DATE(
                            JSON_UNQUOTE(JSON_EXTRACT(sirene_raw, '$.uniteLegale.dateCreationUniteLegale')),
                            '%Y-%m-%d'
                        )) / 365.25 / 5
                    ) * 5 AS bucket,
                    COUNT(*) AS cnt
                ")
                ->groupBy('bucket')
                ->orderBy('bucket');

            if ($famille) {
                $query->whereRaw($this->familleSql . ' = ?', [$famille]);
            }

            $rows = $query->get();

            // Filtrer les valeurs aberrantes (âge négatif ou > 100 ans)
            return $rows
                ->filter(fn ($r) => $r->bucket >= 0 && $r->bucket <= 100)
                ->map(fn ($r) => [
                    'bucket'     => (int) $r->bucket,
                    'label'      => ((int) $r->bucket) . '–' . ((int) $r->bucket + 4) . ' ans',
                    'count'      => (int) $r->cnt,
                ])
                ->values();
        });

        return response()->json($result);
    }

    /**
     * Signaux pré-cession : analyse des modifications BODACC précédant une cession de fonds.
     *
     * Retourne :
     *   - stats       : % de cessions précédées d'un signal dans les 12 mois
     *   - signaux_actifs : entreprises avec modifications récentes (12 mois) sans cession enregistrée
     *
     * GET /api/module-cessions/analyse/signaux-precession
     * Params : year (2024|2025), famille (optionnel)
     */
    public function signauxPrecession(Request $request): JsonResponse
    {
        $this->validateFilters($request);
        $year    = in_array((int) $request->get('year', 2025), [2024, 2025]) ? (int) $request->get('year', 2025) : 2025;
        $famille = $request->get('famille', '');

        $cacheKey = "signaux_precession_{$year}_" . md5((string) $famille);

        $result = \Illuminate\Support\Facades\Cache::remember($cacheKey, 1800, function () use ($year, $famille) {
            // ── Étape 1 : Stats historiques ───────────────────────────────────
            $cessionQuery = "
                SELECT c.siren, c.date_publication as date_cession
                FROM bodacc_scan c
                WHERE c.type_annonce = 'cession_fonds'
                  AND c.scan_year = {$year}
                  AND c.date_publication IS NOT NULL
            ";
            if ($famille) {
                $sqlFamille = $this->familleSql;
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

            $total   = (int) ($statsRow->total_cessions ?? 0);
            $stats   = [
                'total_cessions'   => $total,
                'avec_signal'      => (int) ($statsRow->avec_signal ?? 0),
                'pct_avec_signal'  => $total > 0 ? round(($statsRow->avec_signal / $total) * 100, 1) : 0,
                'signal_admin'     => (int) ($statsRow->signal_admin ?? 0),
                'pct_admin'        => $total > 0 ? round(($statsRow->signal_admin / $total) * 100, 1) : 0,
                'signal_capital'   => (int) ($statsRow->signal_capital ?? 0),
                'pct_capital'      => $total > 0 ? round(($statsRow->signal_capital / $total) * 100, 1) : 0,
                'signal_siege'     => (int) ($statsRow->signal_siege ?? 0),
                'pct_siege'        => $total > 0 ? round(($statsRow->signal_siege / $total) * 100, 1) : 0,
            ];

            // ── Étape 2 : Signaux actifs (vendeurs potentiels non encore recensés) ────
            // SIREN ayant une modification dans les 12 derniers mois,
            // sans cession_fonds enregistrée depuis 2024.
            $signauxActifsQuery = DB::table('bodacc_scan AS m')
                ->select([
                    'm.siren',
                    DB::raw('MAX(m.commercant) AS commercant'),
                    DB::raw('MAX(m.date_publication) AS derniere_modification'),
                    DB::raw('MAX(m.code_naf) AS code_naf'),
                    DB::raw("LEFT(MAX(m.code_postal), 2) AS departement"),
                    DB::raw('COUNT(*) AS nb_modifications'),
                ])
                ->where('m.type_annonce', 'modification')
                ->where('m.date_publication', '>=', DB::raw('DATE_SUB(NOW(), INTERVAL 12 MONTH)'))
                ->whereNotIn('m.siren', function ($sub) {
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

            $signauxActifs = $signauxActifsQuery
                ->groupBy('m.siren')
                ->orderByDesc('nb_modifications')
                ->orderByDesc('derniere_modification')
                ->limit(30)
                ->get()
                ->map(fn ($r) => [
                    'siren'               => $r->siren,
                    'nom'                 => $r->commercant,
                    'derniere_modification' => $r->derniere_modification,
                    'code_naf'            => $r->code_naf,
                    'famille'             => $r->code_naf ? $this->nafService->famille($r->code_naf) : null,
                    'departement'         => $r->departement,
                    'nb_modifications'    => (int) $r->nb_modifications,
                ]);

            return [
                'stats'          => $stats,
                'signaux_actifs' => $signauxActifs,
            ];
        });

        return response()->json($result);
    }

    /**
     * Top acquéreurs actifs identifiés dans les annonces BODACC cession_fonds.
     *
     * Le champ listepersonnes (acheteur) est un JSON stringifié imbriqué dans bodacc_raw :
     *   bodacc_raw.fields.listepersonnes → string JSON → { personne: { denomination, numeroImmatriculation... } }
     *
     * GET /api/module-cessions/analyse/acquereurs
     * Params : year, famille (optionnel), top (défaut 20, max 50)
     */
    public function acquereurs(Request $request): JsonResponse
    {
        $this->validateFilters($request, ['top' => ['integer', 'min:5', 'max:50']]);
        $year    = in_array((int) $request->get('year', 2025), [2024, 2025]) ? (int) $request->get('year', 2025) : 2025;
        $famille = $request->get('famille', '');
        $top     = min(50, max(5, (int) $request->get('top', 20)));

        $cacheKey = "acquereurs_{$year}_" . md5((string) $famille) . "_{$top}";

        $result = \Illuminate\Support\Facades\Cache::remember($cacheKey, 1800, function () use ($year, $famille, $top) {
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

            $acquereurs = [];

            // Traitement en chunks pour éviter les pics mémoire
            $query->chunk(2000, function ($rows) use (&$acquereurs) {
                foreach ($rows as $row) {
                    $lp = json_decode($row->lp_str ?? '', true);
                    if (!is_array($lp)) {
                        continue;
                    }

                    $personne = $lp['personne'] ?? null;
                    if (!$personne) {
                        continue;
                    }

                    $denom        = trim($personne['denomination'] ?? '');
                    if ($denom === '') {
                        continue;
                    }

                    $siren        = str_replace(' ', '', $personne['numeroImmatriculation']['numeroIdentification'] ?? '');
                    $typePersonne = $personne['typePersonne'] ?? 'pm';

                    // Clé d'agrégation stable :
                    // - si SIREN présent : on agrège par SIREN (évite les doublons / fusions erronées)
                    // - sinon : clé composite normalisée type_personne + denomination
                    if ($siren !== '') {
                        $key = 'siren:' . $siren;
                    } else {
                        $normalizedDenom = mb_strtolower(trim(preg_replace('/\s+/', ' ', $denom)));
                        $key             = 'type:' . $typePersonne . '|denom:' . $normalizedDenom;
                    }

                    if (!isset($acquereurs[$key])) {
                        $acquereurs[$key] = [
                            'nom'           => $denom,
                            'siren'         => $siren,
                            'type_personne' => $typePersonne,
                            'count'         => 0,
                            'depts'         => [],
                        ];
                    }
                    $acquereurs[$key]['count']++;
                    if ($row->dept) {
                        $acquereurs[$key]['depts'][$row->dept] = ($acquereurs[$key]['depts'][$row->dept] ?? 0) + 1;
                    }
                }
            });

            // Trier par nombre d'acquisitions
            usort($acquereurs, fn ($a, $b) => $b['count'] - $a['count']);

            // Top N — nettoyer le tableau des départements intermédiaire
            return array_values(array_map(function ($a) {
                arsort($a['depts']);
                $a['top_departement'] = array_key_first($a['depts']) ?? null;
                $a['nb_departements'] = count($a['depts']);
                unset($a['depts']);
                return $a;
            }, array_slice($acquereurs, 0, $top)));
        });

        return response()->json($result);
    }

    // =========================================================================
    // Private
    // =========================================================================

    /**
     * Validation centralisée des filtres communs + règles supplémentaires par endpoint.
     */
    private function validateFilters(Request $request, array $extra = []): void
    {
        $request->validate(array_merge([
            'year'       => ['nullable', 'integer', 'in:2024,2025'],
            'type_acte'  => ['nullable', 'string', 'in:vente,location_gerance,apport,'],
            'famille'    => ['nullable', 'string', 'max:100'],
            'departement'=> ['nullable', 'string', 'max:3'],
            'date_min'   => ['nullable', 'string', 'regex:/^\d{4}-\d{2}$/'],
            'date_max'   => ['nullable', 'string', 'regex:/^\d{4}-\d{2}$/'],
        ], $extra));
    }

    /**
     * Query de base restreinte à type_annonce = 'cession_fonds' + filtres communs.
     */
    private function baseQuery(Request $request, bool $withDept = true)
    {
        $year = in_array((int) $request->get('year', 2025), [2024, 2025]) ? (int) $request->get('year', 2025) : 2025;

        $query = BodaccScan::where('scan_year', $year)
            ->where('type_annonce', 'cession_fonds')
            ->whereNotIn('sous_type', ['rectificatif', 'annulation']);

        // Période
        if ($dateMin = $request->get('date_min')) {
            $query->where('date_publication', '>=', $dateMin . '-01');
        }
        if ($dateMax = $request->get('date_max')) {
            $query->where('date_publication', '<=', $dateMax . '-31');
        }

        // Type d'acte
        $typeActe = $request->get('type_acte');
        $acteExpr = "JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.acte'))";
        if ($typeActe === 'apport') {
            $query->whereRaw("{$acteExpr} LIKE '%pport%'");
        } elseif ($typeActe === 'location_gerance') {
            $query->whereRaw("{$acteExpr} LIKE '%locataire%'");
        } elseif ($typeActe === 'vente') {
            $query->whereRaw("{$acteExpr} NOT LIKE '%pport%'")
                  ->whereRaw("{$acteExpr} NOT LIKE '%locataire%'");
        }

        // Département (filtre optionnel)
        if ($withDept && ($dept = $request->get('departement'))) {
            $query->where('code_postal', 'LIKE', substr($dept, 0, 2) . '%');
        }

        return $query;
    }
}
