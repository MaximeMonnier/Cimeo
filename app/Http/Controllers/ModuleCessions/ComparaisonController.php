<?php

namespace App\Http\Controllers\ModuleCessions;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\ApiResponds;
use App\Models\BodaccScan;
use App\Services\NafService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Comparaison & Réconciliation BODACC vs Altares — multi-années.
 *
 * Remplace ReconciliationController (2025 uniquement) et ComparaisonAnnuelleController.
 * Toutes les méthodes de réconciliation acceptent ?year=2025 (défaut) ou ?year=2024.
 */
class ComparaisonController extends Controller
{
    use ApiResponds;

    /** Référence Altares — cessions de fonds BODACC (source : Baromètre Altares) */
    private const ALTARES_REF = [
        2025 => 31700,   // Baromètre Altares — Cessions de Fonds 2025
        2024 => 31703,   // Baromètre Altares — Cessions de Fonds 2024
        2023 => null,    // Non disponible — à compléter depuis rapport Altares 2023
        2022 => null,    // Non disponible — à compléter depuis rapport Altares 2022
    ];

    /** Codes SIRENE par forme juridique */
    private const FORME_MAP = [
        'SARL'  => ['5499'],
        'EURL'  => ['5498'],
        'SAS'   => ['5710', '5720'],
        'EI'    => ['1000', '1100'],
    ];

    /** Codes tranche effectif SIRENE */
    private const TRANCHE_MAP = [
        '0-9'    => ['NN', '00', '01', '02', '03'],
        '10-49'  => ['11', '12'],
        '50-249' => ['21', '22', '31'],
        '+250'   => ['32', '41', '42', '51', '52', '53'],
    ];

    private string $familleSql;

    public function __construct(NafService $nafService)
    {
        $this->familleSql = $nafService->buildFamilleSQL('code_naf', withDot: false);
    }

    // =========================================================================
    // Page Inertia
    // =========================================================================

    /**
     * Page Inertia de comparaison.
     *
     * GET /module-cessions/comparaison?mode=global|compare&year_a=2023&year_b=2024
     *
     * mode=global (défaut) → vue toutes les années + graphique multi-lignes
     * mode=compare         → vue paire d'années + graphique mensuel 2 lignes
     */
    public function page(Request $request): InertiaResponse
    {
        $availableYears = $this->getAvailableYears();
        [$yearA, $yearB] = $this->resolveYearPair($request, $availableYears);
        $viewMode = in_array($request->input('mode'), ['global', 'compare'], true)
            ? $request->input('mode')
            : 'global';

        return Inertia::render('ModuleCessions/Comparaison', [
            // Vue globale — toutes les années
            'all_years_kpis'    => $this->computeAllYearsKpis($availableYears),
            'all_years_mensuel' => $this->computeAllYearsMensuel($availableYears),
            // Vue comparaison — paire d'années
            'kpis'              => $this->computeKpis($yearA, $yearB),
            'mensuel_compare'   => $this->computeMensuel($yearA, $yearB),
            'secteurs_compare'  => $this->computeSecteurs($yearA, $yearB),
            // Commun
            'year_a'            => $yearA,
            'year_b'            => $yearB,
            'available_years'   => $availableYears,
            'view_mode'         => $viewMode,
        ]);
    }

    // =========================================================================
    // Réconciliation par année (ex-ReconciliationController)
    // =========================================================================

    /**
     * Statistiques de réconciliation avec filtres actifs.
     *
     * GET /api/module-cessions/comparaison/stats?year=2025
     */
    public function stats(Request $request): JsonResponse
    {
        return $this->apiSuccess($this->computeStats($request, $this->resolveYear($request)));
    }

    private function computeStats(Request $request, int $year): array
    {
        $brutTotal   = BodaccScan::where('scan_year', $year)
            ->where('type_annonce', 'cession_fonds')
            ->count();

        $query       = $this->buildFilteredQuery($request, $year);
        $ajusteTotal = (clone $query)->count();

        $decomposition = (clone $query)
            ->selectRaw('COALESCE(sous_type, "") AS sous_type_key, COUNT(*) AS count')
            ->groupBy(DB::raw('COALESCE(sous_type, "")'))
            ->orderByDesc('count')
            ->get()
            ->map(fn ($r) => [
                'sous_type' => $r->sous_type_key === '' ? null : $r->sous_type_key,
                'label'     => $r->sous_type_key === '' ? '(vide)' : $r->sous_type_key,
                'count'     => (int) $r->count,
                'pct'       => $ajusteTotal > 0
                    ? round($r->count / $ajusteTotal * 100, 1)
                    : 0.0,
            ]);

        $inpiEnriched = (clone $query)->whereNotNull('inpi_enriched_at')->count();
        $inpiPct      = $ajusteTotal > 0 ? round($inpiEnriched / $ajusteTotal * 100, 1) : 0.0;

        $altaresRef   = self::ALTARES_REF[$year] ?? null;
        $ecartAltares = $altaresRef !== null ? $ajusteTotal - $altaresRef : null;
        $ecartPct     = $brutTotal > 0
            ? round(abs($brutTotal - $ajusteTotal) / $brutTotal * 100, 1)
            : 0.0;

        return [
            'year'          => $year,
            'brut_total'    => $brutTotal,
            'ajuste_total'  => $ajusteTotal,
            'ecart_pct'     => $ecartPct,
            'ecart_altares' => $ecartAltares,
            'altares_ref'   => $altaresRef,
            'decomposition' => $decomposition,
            'inpi_enriched' => $inpiEnriched,
            'inpi_pct'      => $inpiPct,
        ];
    }

    /**
     * Liste des sous_types distincts pour une année.
     *
     * GET /api/module-cessions/comparaison/sous-types?year=2025
     */
    public function sousTypes(Request $request): JsonResponse
    {
        return $this->apiSuccess(['data' => $this->computeSousTypes($this->resolveYear($request))]);
    }

    private function computeSousTypes(int $year): array
    {
        $total = BodaccScan::where('scan_year', $year)
            ->where('type_annonce', 'cession_fonds')
            ->count();

        return BodaccScan::where('scan_year', $year)
            ->where('type_annonce', 'cession_fonds')
            ->selectRaw('sous_type, COUNT(*) AS count')
            ->groupBy('sous_type')
            ->orderByDesc('count')
            ->get()
            ->map(fn ($r) => [
                'sous_type' => $r->sous_type,
                'label'     => $r->sous_type ?? '(vide)',
                'count'     => (int) $r->count,
                'pct'       => $total > 0
                    ? round($r->count / $total * 100, 1)
                    : 0.0,
            ])->all();
    }

    /**
     * Export CSV du périmètre ajusté.
     *
     * GET /api/module-cessions/comparaison/export?year=2025
     */
    public function export(Request $request): Response
    {
        $year = $this->resolveYear($request);
        $rows = $this->buildFilteredQuery($request, $year)
            ->select([
                'siren', 'raison_sociale', 'sous_type', 'date_publication',
                'code_naf', 'tranche_effectif', 'code_postal', 'forme_juridique', 'tribunal',
                'capital_social', 'nom_dirigeant', 'fonction_dirigeant',
                DB::raw('CASE WHEN inpi_enriched_at IS NOT NULL THEN 1 ELSE 0 END AS is_inpi_enriched'),
            ])
            ->orderBy('date_publication', 'desc')
            ->get();

        $filename = "reconciliation_cessions_{$year}_" . date('Y-m-d_His') . '.csv';

        $callback = function () use ($rows) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($file, [
                'SIREN', 'Raison sociale', 'Sous-type', 'Date publication',
                'Code NAF', 'Tranche effectif', 'Code postal', 'Forme juridique', 'Tribunal',
                'Capital social (€)', 'Dirigeant', 'Fonction dirigeant', 'INPI enrichi',
            ], ';');
            foreach ($rows as $row) {
                fputcsv($file, [
                    $row->siren, $row->raison_sociale, $row->sous_type,
                    $row->date_publication, $row->code_naf, $row->tranche_effectif,
                    $row->code_postal, $row->forme_juridique, $row->tribunal,
                    $row->capital_social ?? '',
                    $row->nom_dirigeant ?? '',
                    $row->fonction_dirigeant ?? '',
                    ($row->is_inpi_enriched ?? 0) ? 'Oui' : 'Non',
                ], ';');
            }
            fclose($file);
        };

        return response()->stream($callback, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    // =========================================================================
    // Comparaison N vs N-1 (ex-ComparaisonAnnuelleController)
    // =========================================================================

    /**
     * KPIs de comparaison (années dynamiques).
     *
     * GET /api/module-cessions/comparaison/kpis
     */
    public function kpis(Request $request): JsonResponse
    {
        $availableYears = $this->getAvailableYears();
        [$yearA, $yearB] = $this->resolveYearPair($request, $availableYears);
        return $this->apiSuccess($this->computeKpis($yearA, $yearB));
    }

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

    /**
     * Évolution mensuelle (années dynamiques).
     *
     * GET /api/module-cessions/comparaison/mensuel
     */
    public function mensuel(Request $request): JsonResponse
    {
        $availableYears = $this->getAvailableYears();
        [$yearA, $yearB] = $this->resolveYearPair($request, $availableYears);
        return $this->apiSuccess(['data' => $this->computeMensuel($yearA, $yearB)]);
    }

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

    /**
     * Comparaison sectorielle (années dynamiques).
     *
     * GET /api/module-cessions/comparaison/secteurs
     */
    public function secteurs(Request $request): JsonResponse
    {
        $availableYears = $this->getAvailableYears();
        [$yearA, $yearB] = $this->resolveYearPair($request, $availableYears);
        return $this->apiSuccess(['data' => $this->computeSecteurs($yearA, $yearB)]);
    }

    private function computeSecteurs(int $yearA, int $yearB): array
    {
        $years = [$yearA, $yearB];

        $rows = BodaccScan::whereIn('scan_year', $years)
            ->where('type_annonce', 'cession_fonds')
            ->selectRaw('scan_year, (' . $this->familleSql . ') AS famille, COUNT(*) AS count')
            ->groupBy('scan_year', DB::raw('(' . $this->familleSql . ')'))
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

    // =========================================================================
    // Private helpers
    // =========================================================================

    private function resolveYear(Request $request): int
    {
        $year = (int) $request->input('year', 2025);
        return in_array($year, [2022, 2023, 2024, 2025], true) ? $year : 2025;
    }

    /** KPIs par année pour la vue globale, incluant la référence Altares. */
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

        // Ordre chronologique croissant pour le graphique
        usort($result, fn ($a, $b) => $a['year'] <=> $b['year']);

        return $result;
    }

    /** Évolution mensuelle pour toutes les années disponibles (graphique multi-lignes). */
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

        // Initialise 12 mois × toutes les années à 0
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

    /** Années disponibles dans bodacc_scan pour les cessions. */
    private function getAvailableYears(): array
    {
        return BodaccScan::where('type_annonce', 'cession_fonds')
            ->distinct()
            ->orderByDesc('scan_year')
            ->pluck('scan_year')
            ->map(fn ($y) => (int) $y)
            ->values()
            ->all();
    }

    /**
     * Résout la paire (year_a, year_b) depuis la requête.
     * year_a = année de référence (plus ancienne), year_b = année courante (plus récente).
     * Par défaut : les deux années les plus récentes disponibles.
     */
    private function resolveYearPair(Request $request, array $availableYears): array
    {
        $defaultB = $availableYears[0] ?? (int) date('Y');
        // When only one scanned year exists, default year_a to the same year (no fabricated year)
        $defaultA = $availableYears[1] ?? $defaultB;

        $reqB = (int) $request->input('year_b', $defaultB);
        $reqA = (int) $request->input('year_a', $defaultA);

        // Reject years not present in bodacc_scan; fall back to defaults
        $yearB = (!empty($availableYears) && in_array($reqB, $availableYears, true)) ? $reqB : $defaultB;
        $yearA = (!empty($availableYears) && in_array($reqA, $availableYears, true)) ? $reqA : $defaultA;

        // Sanity: when multiple years are available, year_b must be strictly > year_a
        if (count($availableYears) > 1 && $yearB <= $yearA) {
            $yearB = $defaultB;
            $yearA = $defaultA;
        }

        return [$yearA, $yearB];
    }

    private function buildFilteredQuery(Request $request, int $year)
    {
        $query = BodaccScan::where('scan_year', $year)
            ->where('type_annonce', 'cession_fonds');

        // ── Sous-types ────────────────────────────────────────────────────────
        $sousTypes = $request->input('sous_types');
        if ($sousTypes !== null) {
            $sousTypes    = (array) $sousTypes;
            $includeNull  = in_array('__null__', $sousTypes, true);
            $regularTypes = array_values(array_filter($sousTypes, fn ($s) => $s !== '__null__'));

            $query->where(function ($q) use ($regularTypes, $includeNull) {
                if (!empty($regularTypes)) {
                    $q->orWhereIn('sous_type', $regularTypes);
                }
                if ($includeNull) {
                    $q->orWhereNull('sous_type');
                }
            });
        }

        // ── Période ───────────────────────────────────────────────────────────
        if ($dateMin = $request->get('date_min')) {
            $query->where('date_publication', '>=', $dateMin . '-01');
        }
        if ($dateMax = $request->get('date_max')) {
            $query->where('date_publication', '<=', $dateMax . '-31');
        }

        // ── Forme juridique ───────────────────────────────────────────────────
        $formes = (array) $request->input('formes_juridiques', []);
        if (!empty($formes)) {
            $allKnownCodes = array_merge(...array_values(self::FORME_MAP));
            $query->where(function ($q) use ($formes, $allKnownCodes) {
                foreach ($formes as $forme) {
                    if ($forme === 'AUTRES') {
                        $q->orWhereNotIn('forme_juridique', $allKnownCodes);
                        $q->orWhereNull('forme_juridique');
                    } elseif (isset(self::FORME_MAP[$forme])) {
                        $q->orWhereIn('forme_juridique', self::FORME_MAP[$forme]);
                    }
                }
            });
        }

        // ── Type d'acte (JSON_EXTRACT) ────────────────────────────────────────
        $typeActes = (array) $request->input('type_acte', []);
        if (!empty($typeActes) && count($typeActes) < 3) {
            $acteExpr = "JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.acte'))";
            $query->where(function ($q) use ($typeActes, $acteExpr) {
                $q->whereIn('sous_type', ['rectificatif', 'annulation']);
                foreach ($typeActes as $type) {
                    match ($type) {
                        'apport'   => $q->orWhereRaw(
                            "sous_type NOT IN ('rectificatif', 'annulation') AND {$acteExpr} LIKE '%pport%'"
                        ),
                        'location' => $q->orWhereRaw(
                            "sous_type NOT IN ('rectificatif', 'annulation') AND {$acteExpr} LIKE '%locataire%'"
                        ),
                        'cession'  => $q->orWhereRaw(
                            "sous_type NOT IN ('rectificatif', 'annulation') AND ({$acteExpr} IS NULL OR ({$acteExpr} NOT LIKE '%pport%' AND {$acteExpr} NOT LIKE '%locataire%'))"
                        ),
                        default    => null,
                    };
                }
            });
        }

        // ── Tranche effectif ──────────────────────────────────────────────────
        $tranches = (array) $request->input('tranches_effectif', []);
        if (!empty($tranches)) {
            $query->where(function ($q) use ($tranches) {
                $includeNr = in_array('NR', $tranches, true);
                $codes     = [];
                foreach ($tranches as $t) {
                    if (isset(self::TRANCHE_MAP[$t])) {
                        $codes = array_merge($codes, self::TRANCHE_MAP[$t]);
                    }
                }
                if (!empty($codes)) {
                    $q->orWhereIn('tranche_effectif', $codes);
                }
                if ($includeNr) {
                    $q->orWhereNull('tranche_effectif');
                }
            });
        }

        return $query;
    }

    private function isPartialYear(int $year): bool
    {
        $months = BodaccScan::where('scan_year', $year)
            ->where('type_annonce', 'cession_fonds')
            ->selectRaw("DATE_FORMAT(date_publication, '%Y-%m') AS ym")
            ->distinct()
            ->count();

        return $months < 12;
    }
}
