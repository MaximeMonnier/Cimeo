<?php

namespace App\Http\Controllers\ModuleCessions;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class EntreprisesController extends Controller
{
    /**
     * Liste paginée des entreprises détectées.
     * Fusionne bodacc_scan_2025 (BODACC A+B) et rcs_changes_2025 (DataInfogreffe).
     *
     * GET /api/module-cessions/entreprises
     */
    public function index(Request $request): JsonResponse
    {
        $perPage  = in_array((int) $request->get('per_page', 25), [25, 50, 100])
            ? (int) $request->get('per_page', 25)
            : 25;
        $page     = max(1, (int) $request->get('page', 1));
        $sortBy   = in_array($request->get('sort_by'), ['date_signal', 'raison_sociale', 'type_signal'])
            ? $request->get('sort_by')
            : 'date_signal';
        $sortDir  = $request->get('sort_dir', 'desc') === 'asc' ? 'asc' : 'desc';

        [$bodaccQuery, $rcsQuery] = $this->buildQueries($request);

        $union = $bodaccQuery !== null
            ? ($rcsQuery !== null ? $bodaccQuery->unionAll($rcsQuery) : $bodaccQuery)
            : ($rcsQuery ?? DB::table('bodacc_scan')->whereRaw('0=1'));

        $sql      = $union->toSql();
        $bindings = $union->getBindings();

        $wrapper = DB::table(DB::raw("({$sql}) as combined"))
            ->addBinding($bindings, 'where');

        $total = (clone $wrapper)->count();

        $rows = (clone $wrapper)
            ->orderBy($sortBy, $sortDir)
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();

        return response()->json([
            'data'         => $rows,
            'total'        => $total,
            'per_page'     => $perPage,
            'current_page' => $page,
            'last_page'    => max(1, (int) ceil($total / $perPage)),
        ]);
    }

    /**
     * Export CSV (même filtres que index, sans pagination).
     *
     * GET /api/module-cessions/entreprises/export
     */
    public function export(Request $request): Response
    {
        [$bodaccQuery, $rcsQuery] = $this->buildQueries($request);

        $union = $bodaccQuery !== null
            ? ($rcsQuery !== null ? $bodaccQuery->unionAll($rcsQuery) : $bodaccQuery)
            : ($rcsQuery ?? DB::table('bodacc_scan')->whereRaw('0=1'));

        $sql      = $union->toSql();
        $bindings = $union->getBindings();

        $rows = DB::table(DB::raw("({$sql}) as combined"))
            ->addBinding($bindings, 'where')
            ->orderBy('date_signal', 'desc')
            ->get();

        $filename = 'entreprises_cessions_' . date('Y-m-d_His') . '.csv';
        $headers  = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($rows) {
            $file = fopen('php://output', 'w');
            // BOM UTF-8 pour Excel
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($file, [
                'SIREN', 'Raison sociale', 'Type signal', 'Sous-type',
                'Date', 'Code NAF', 'Tranche effectif', 'Code postal',
                'Forme juridique', 'SIRENE enrichi', 'Source',
            ], ';');
            foreach ($rows as $row) {
                fputcsv($file, [
                    $row->siren,
                    $row->raison_sociale,
                    $row->type_signal,
                    $row->sous_type,
                    $row->date_signal,
                    $row->code_naf,
                    $row->tranche_effectif,
                    $row->code_postal,
                    $row->forme_juridique,
                    $row->is_enriched ? 'Oui' : 'Non',
                    $row->source,
                ], ';');
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    // =========================================================================
    // Helpers privés
    // =========================================================================

    /**
     * Construit les deux sous-requêtes BODACC et RCS selon les filtres.
     * Retourne [bodaccQuery|null, rcsQuery|null].
     */
    private function buildQueries(Request $request): array
    {
        $year      = in_array((int) $request->get('scan_year', 2025), [2024, 2025])
            ? (int) $request->get('scan_year', 2025)
            : 2025;
        $types     = (array) $request->input('type_annonce', []);
        $sousTypes = (array) $request->input('sous_type', []);
        $search    = trim((string) $request->get('search', ''));
        $dateMin   = $request->get('date_min');   // format YYYY-MM
        $dateMax   = $request->get('date_max');   // format YYYY-MM
        $cp        = $request->get('code_postal');
        $naf       = $request->get('code_naf');
        $effectif  = $request->get('tranche_effectif');

        // Détermine quelles sources inclure
        $hasRcsType    = in_array('rcs', $types, true);
        $hasBodacTypes = !empty(array_diff($types, ['rcs']));
        $typesFiltered = !empty($types);

        // Inclure BODACC : si pas de filtre type, ou si types contient autre chose que 'rcs'
        $includeBodacc = !$typesFiltered || $hasBodacTypes;
        // Inclure RCS : seulement en 2025 (table dédiée), et si filtre type le permet
        $includeRcs = $year === 2025 && (!$typesFiltered || $hasRcsType);

        // Si filtres BODACC-only actifs (cp, naf, effectif, sous_type) → exclure RCS
        if (!empty($cp) || !empty($naf) || !empty($effectif) || !empty($sousTypes)) {
            $includeRcs = false;
        }

        $bodaccQuery = null;
        $rcsQuery    = null;

        // ─── BODACC query ─────────────────────────────────────────────────────
        if ($includeBodacc) {
            $bodaccQuery = DB::table('bodacc_scan')
                ->where('scan_year', $year)
                ->select([
                    'siren',
                    // Priorité : colonne DB → bodacc_raw → sirene_raw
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
                ]);

            // Filtre type (seulement les types non-'rcs')
            if ($hasBodacTypes) {
                $bodaccTypes = array_values(array_diff($types, ['rcs']));
                $bodaccQuery->whereIn('type_annonce', $bodaccTypes);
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
                $bodaccQuery->where('date_publication', '<=', $dateMax . '-31');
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
        }

        // ─── RCS query (2025 uniquement) ──────────────────────────────────────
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
                $rcsQuery->where('date_changement', '<=', $dateMax . '-31');
            }
        }

        return [$bodaccQuery, $rcsQuery];
    }
}
