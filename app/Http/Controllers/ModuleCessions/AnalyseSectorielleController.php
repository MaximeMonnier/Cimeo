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

            $rows = $query
                ->selectRaw('code_naf, COUNT(*) as cnt')
                ->groupBy('code_naf')
                ->orderByDesc('cnt')
                ->limit($top)
                ->get();

            $total = $rows->sum('cnt');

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

    // =========================================================================
    // Private
    // =========================================================================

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
