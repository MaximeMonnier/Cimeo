<?php

namespace App\Http\Controllers\ModuleCessions;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\ApiResponds;
use App\Http\Controllers\Concerns\SanitizesCsvOutput;
use App\Http\Requests\CessionEntreprisesRequest;
use App\Repository\CessionsRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class EntreprisesController extends Controller
{
    use ApiResponds, SanitizesCsvOutput;

    public function __construct(private CessionsRepository $repository)
    {
    }

    /**
     * Page Inertia de la liste des entreprises détectées.
     *
     * GET /module-cessions/entreprises
     */
    public function page(CessionEntreprisesRequest $request): Response
    {
        return Inertia::render('ModuleCessions/Entreprises', [
            'entreprises' => $this->buildPageData($request),
        ]);
    }

    /**
     * Liste paginée des entreprises détectées.
     * Fusionne bodacc_scan_2025 (BODACC A+B) et rcs_changes_2025 (DataInfogreffe).
     *
     * GET /api/module-cessions/entreprises
     */
    public function index(CessionEntreprisesRequest $request): JsonResponse
    {
        return $this->apiSuccess($this->buildPageData($request));
    }

    private function buildPageData(CessionEntreprisesRequest $request): array
    {
        $perPage        = in_array((int) $request->get('per_page', 25), [25, 50, 100])
            ? (int) $request->get('per_page', 25)
            : 25;
        $page           = max(1, (int) $request->get('page', 1));
        $sortBy         = in_array($request->get('sort_by'), ['date_signal', 'raison_sociale', 'type_signal', 'capital_social'])
            ? $request->get('sort_by')
            : 'date_signal';
        $sortDir        = $request->get('sort_dir', 'desc') === 'asc' ? 'asc' : 'desc';
        $hasOpportunity = filter_var($request->get('has_opportunity', false), FILTER_VALIDATE_BOOLEAN);

        [$bodaccQuery, $rcsQuery] = $this->repository->buildFilteredQuery($request);

        $union = $bodaccQuery !== null
            ? ($rcsQuery !== null ? $bodaccQuery->unionAll($rcsQuery) : $bodaccQuery)
            : ($rcsQuery ?? DB::table('bodacc_scan')->whereRaw('0=1'));

        $sql      = $union->toSql();
        $bindings = $union->getBindings();

        $wrapper = DB::table(DB::raw("({$sql}) as combined"))
            ->addBinding($bindings, 'where');

        // Filtre "Avec opportunité M&A uniquement" — filtre sur le résultat de l'union
        if ($hasOpportunity) {
            $wrapper->whereIn('siren', function ($sub) {
                $sub->select('companies.siren')
                    ->from('companies')
                    ->join('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
                    ->where('companies.is_target', true);
            });
        }

        $total = (clone $wrapper)->count();

        $rows = (clone $wrapper)
            ->orderBy($sortBy, $sortDir)
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();

        // Enrichissement M&A : une seule requête pour tous les SIRENs de la page
        $rows = $this->repository->attachOpportunityData($rows);

        return [
            'data'         => $rows,
            'total'        => $total,
            'per_page'     => $perPage,
            'current_page' => $page,
            'last_page'    => max(1, (int) ceil($total / $perPage)),
        ];
    }

    /**
     * Export CSV (même filtres que index, sans pagination).
     *
     * GET /api/module-cessions/entreprises/export
     */
    public function export(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $hasOpportunity = filter_var($request->get('has_opportunity', false), FILTER_VALIDATE_BOOLEAN);

        [$bodaccQuery, $rcsQuery] = $this->repository->buildFilteredQuery($request);

        $union = $bodaccQuery !== null
            ? ($rcsQuery !== null ? $bodaccQuery->unionAll($rcsQuery) : $bodaccQuery)
            : ($rcsQuery ?? DB::table('bodacc_scan')->whereRaw('0=1'));

        $sql      = $union->toSql();
        $bindings = $union->getBindings();

        $wrapper = DB::table(DB::raw("({$sql}) as combined"))
            ->addBinding($bindings, 'where');

        if ($hasOpportunity) {
            $wrapper->whereIn('siren', function ($sub) {
                $sub->select('companies.siren')
                    ->from('companies')
                    ->join('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
                    ->where('companies.is_target', true);
            });
        }

        $rows = $wrapper->orderBy('date_signal', 'desc')->get();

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
                'Capital social (€)', 'Dirigeant', 'Fonction dirigeant',
                'Nb établissements', 'Bilans PDF INPI', 'INPI enrichi',
            ], ';');
            foreach ($rows as $row) {
                fputcsv($file, [
                    $row->siren,
                    $this->sanitizeCsvField((string) ($row->raison_sociale ?? '')),
                    $this->sanitizeCsvField((string) ($row->type_signal ?? '')),
                    $this->sanitizeCsvField((string) ($row->sous_type ?? '')),
                    $row->date_signal,
                    $row->code_naf,
                    $row->tranche_effectif,
                    $row->code_postal,
                    $this->sanitizeCsvField((string) ($row->forme_juridique ?? '')),
                    $row->is_enriched ? 'Oui' : 'Non',
                    $row->source,
                    $this->sanitizeCsvField((string) ($row->capital_social ?? '')),
                    $this->sanitizeCsvField((string) ($row->nom_dirigeant ?? '')),
                    $this->sanitizeCsvField((string) ($row->fonction_dirigeant ?? '')),
                    $row->nb_etablissements ?? '',
                    ($row->inpi_has_bilans_pdf ?? 0) ? 'Oui' : 'Non',
                    ($row->is_inpi_enriched ?? 0) ? 'Oui' : 'Non',
                ], ';');
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
