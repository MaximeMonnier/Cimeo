<?php

namespace App\Http\Controllers\ModuleCessions;

use App\Http\Controllers\Controller;
use App\Models\BodaccScan2025;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class ReconciliationController extends Controller
{
    private const ALTARES_REF = 31700;

    /** Codes SIRENE par forme juridique (categorieJuridiqueUniteLegale) */
    private const FORME_MAP = [
        'SARL'  => ['5499'],
        'EURL'  => ['5498'],
        'SAS'   => ['5710', '5720'], // SAS + SASU
        'EI'    => ['1000', '1100'],
    ];

    /** Codes tranche effectif SIRENE par groupe */
    private const TRANCHE_MAP = [
        '0-9'   => ['NN', '00', '01', '02', '03'],
        '10-49' => ['11', '12'],
        '50-249'=> ['21', '22', '31'],
        '+250'  => ['32', '41', '42', '51', '52', '53'],
    ];

    /**
     * Statistiques de réconciliation avec filtres actifs.
     *
     * GET /api/module-cessions/reconciliation/stats
     */
    public function stats(Request $request): JsonResponse
    {
        // Total brut : fixe, non filtré
        $brutTotal = BodaccScan2025::where('type_annonce', 'cession_fonds')->count();

        $query         = $this->buildFilteredQuery($request);
        $ajusteTotal   = (clone $query)->count();

        // Décomposition par sous_type sur le périmètre ajusté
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

        $ecartAltares = $ajusteTotal - self::ALTARES_REF;
        $ecartPct     = $brutTotal > 0
            ? round(abs($brutTotal - $ajusteTotal) / $brutTotal * 100, 1)
            : 0.0;

        return response()->json([
            'brut_total'    => $brutTotal,
            'ajuste_total'  => $ajusteTotal,
            'ecart_pct'     => $ecartPct,
            'ecart_altares' => $ecartAltares,
            'altares_ref'   => self::ALTARES_REF,
            'decomposition' => $decomposition,
        ]);
    }

    /**
     * Liste de tous les sous_types distincts avec leur volume.
     * Alimente le tableau de décomposition en Component 3.
     *
     * GET /api/module-cessions/reconciliation/sous-types
     */
    public function sousTypes(): JsonResponse
    {
        $total = BodaccScan2025::where('type_annonce', 'cession_fonds')->count();

        $rows = BodaccScan2025::where('type_annonce', 'cession_fonds')
            ->selectRaw('sous_type, COUNT(*) AS count')
            ->groupBy('sous_type')
            ->orderByDesc('count')
            ->get()
            ->map(fn ($r) => [
                'sous_type' => $r->sous_type,                // null possible
                'label'     => $r->sous_type ?? '(vide)',
                'count'     => (int) $r->count,
                'pct'       => $total > 0
                    ? round($r->count / $total * 100, 1)
                    : 0.0,
            ]);

        return response()->json($rows);
    }

    /**
     * Export CSV du périmètre ajusté.
     *
     * GET /api/module-cessions/reconciliation/export
     */
    public function export(Request $request): Response
    {
        $rows = $this->buildFilteredQuery($request)
            ->select([
                'siren', 'raison_sociale', 'sous_type', 'date_publication',
                'code_naf', 'tranche_effectif', 'code_postal', 'forme_juridique', 'tribunal',
            ])
            ->orderBy('date_publication', 'desc')
            ->get();

        $filename = 'reconciliation_cessions_' . date('Y-m-d_His') . '.csv';

        $callback = function () use ($rows) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($file, [
                'SIREN', 'Raison sociale', 'Sous-type', 'Date publication',
                'Code NAF', 'Tranche effectif', 'Code postal', 'Forme juridique', 'Tribunal',
            ], ';');
            foreach ($rows as $row) {
                fputcsv($file, [
                    $row->siren,
                    $row->raison_sociale,
                    $row->sous_type,
                    $row->date_publication,
                    $row->code_naf,
                    $row->tranche_effectif,
                    $row->code_postal,
                    $row->forme_juridique,
                    $row->tribunal,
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
    // Private
    // =========================================================================

    /**
     * Construit la requête filtrée commune à stats() et export().
     * Toujours restreinte à type_annonce = 'cession_fonds'.
     */
    private function buildFilteredQuery(Request $request)
    {
        $query = BodaccScan2025::where('type_annonce', 'cession_fonds');

        // ── Sous-types ───────────────────────────────────────────────────────
        // sous_types[] = liste des valeurs incluses. Null est envoyé comme '__null__'.
        // Si le paramètre est absent → pas de filtre (tout inclus).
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

        // ── Période ──────────────────────────────────────────────────────────
        if ($dateMin = $request->get('date_min')) {
            $query->where('date_publication', '>=', $dateMin . '-01');
        }
        if ($dateMax = $request->get('date_max')) {
            $query->where('date_publication', '<=', $dateMax . '-31');
        }

        // ── Forme juridique ──────────────────────────────────────────────────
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

        // ── Type d'acte (JSON_EXTRACT sur bodacc_raw.fields.acte) ────────────
        // Filtre uniquement quand < 3 des 3 catégories (cession/location/apport) sont incluses.
        // Les sous_types rectificatif/annulation passent toujours (gérés par le filtre sous_types[]).
        $typeActes = (array) $request->input('type_acte', []);
        if (!empty($typeActes) && count($typeActes) < 3) {
            $acteExpr = "JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.acte'))";
            $query->where(function ($q) use ($typeActes, $acteExpr) {
                $q->whereIn('sous_type', ['rectificatif', 'annulation']); // pass-through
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

        // ── Tranche effectif ─────────────────────────────────────────────────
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
