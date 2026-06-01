<?php

namespace App\Http\Controllers\ModuleCessions;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\ApiResponds;
use App\Models\BodaccScan;
use App\Repository\CessionsRepository;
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

    /**
     * ⚡ OPT-C2 (OPTIMISATION.md §20) : tout le calcul des données de page + leur
     * Cache::remember sont déplacés vers `CessionsRepository` (PATTERNS.md §1/§2).
     * Le controller injecte le repository et délègue. Les endpoints de réconciliation
     * (`stats`/`sousTypes`/`export`) conservent leur logique filtrée (interactive, hors
     * chargement de page). `NafService`/`$familleSql` retirés — le CASE WHEN famille
     * vit désormais dans le repository.
     */
    public function __construct(private CessionsRepository $repository) {}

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
        $availableYears = $this->repository->getComparaisonAvailableYears();
        [$yearA, $yearB] = $this->resolveYearPair($request, $availableYears);
        $viewMode = in_array($request->input('mode'), ['global', 'compare'], true)
            ? $request->input('mode')
            : 'global';

        $allYears = $this->repository->getComparaisonAllYearsData($availableYears);
        $pair     = $this->repository->getComparaisonPairData($yearA, $yearB);

        return Inertia::render('ModuleCessions/Comparaison', [
            // Vue globale — toutes les années
            'all_years_kpis'    => $allYears['all_years_kpis'],
            'all_years_mensuel' => $allYears['all_years_mensuel'],
            // Vue comparaison — paire d'années
            'kpis'              => $pair['kpis'],
            'mensuel_compare'   => $pair['mensuel_compare'],
            'secteurs_compare'  => $pair['secteurs_compare'],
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
        [$yearA, $yearB] = $this->resolveYearPair($request, $this->repository->getComparaisonAvailableYears());
        return $this->apiSuccess($this->repository->getComparaisonPairData($yearA, $yearB)['kpis']);
    }

    /**
     * Évolution mensuelle (années dynamiques).
     *
     * GET /api/module-cessions/comparaison/mensuel
     */
    public function mensuel(Request $request): JsonResponse
    {
        [$yearA, $yearB] = $this->resolveYearPair($request, $this->repository->getComparaisonAvailableYears());
        return $this->apiSuccess(['data' => $this->repository->getComparaisonPairData($yearA, $yearB)['mensuel_compare']]);
    }

    /**
     * Comparaison sectorielle (années dynamiques).
     *
     * GET /api/module-cessions/comparaison/secteurs
     */
    public function secteurs(Request $request): JsonResponse
    {
        [$yearA, $yearB] = $this->resolveYearPair($request, $this->repository->getComparaisonAvailableYears());
        return $this->apiSuccess(['data' => $this->repository->getComparaisonPairData($yearA, $yearB)['secteurs_compare']]);
    }

    // =========================================================================
    // Private helpers
    // =========================================================================

    private function resolveYear(Request $request): int
    {
        $year = (int) $request->input('year', 2025);
        return in_array($year, [2022, 2023, 2024, 2025], true) ? $year : 2025;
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
}
