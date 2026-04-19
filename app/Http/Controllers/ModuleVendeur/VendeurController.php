<?php

namespace App\Http\Controllers\ModuleVendeur;

use App\Http\Controllers\Controller;
use App\Repository\VendeurRepository;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class VendeurController extends Controller
{
    public function __construct(private VendeurRepository $repository) {}

    /**
     * Page Dashboard Module Vendeur.
     *
     * GET /module-vendeur
     */
    public function page(Request $request): Response
    {
        $year = in_array((int) $request->get('year', 2025), [2024, 2025])
            ? (int) $request->get('year', 2025)
            : 2025;

        return Inertia::render('ModuleVendeur/Dashboard', [
            'stats'       => $this->repository->getStats(),
            'top_vendeurs'=> $this->repository->getTopVendeurs(10),
            'year'        => $year,
        ]);
    }

    /**
     * Page Vendeurs potentiels.
     *
     * GET /module-vendeur/vendeurs
     */
    public function vendeurs(Request $request): Response
    {
        $filters = $this->extractFilters($request);

        return Inertia::render('ModuleVendeur/Vendeurs', [
            'vendeurs'     => $this->repository->getVendeursPotentiels($filters, 25),
            'filters'      => $filters,
            'familles'     => $this->repository->getDistinctFamilles(),
            'departements' => $this->repository->getDistinctDepartements(),
        ]);
    }

    /**
     * Page Acheteurs actifs.
     *
     * GET /module-vendeur/acquereurs
     */
    public function acquereurs(Request $request): Response
    {
        $year    = in_array((int) $request->get('year', 2025), [2024, 2025])
            ? (int) $request->get('year', 2025)
            : 2025;
        $famille = $request->get('famille', '');

        return Inertia::render('ModuleVendeur/Acquereurs', [
            'acquereurs' => ['data' => $this->repository->getAcquereurs(['year' => $year, 'famille' => $famille, 'top' => 30])],
            'filters'    => ['year' => $year, 'famille' => $famille ?: null],
            'familles'   => $this->repository->getDistinctFamilles(),
            'year'       => $year,
        ]);
    }

    // =========================================================================
    // Private
    // =========================================================================

    private function extractFilters(Request $request): array
    {
        return [
            'famille'       => $request->get('famille', ''),
            'departement'   => $request->get('departement', ''),
            'age_min'       => $request->get('age_min') !== null ? (int) $request->get('age_min') : null,
            'age_max'       => $request->get('age_max') !== null ? (int) $request->get('age_max') : null,
            'nb_signaux_min'=> $request->get('nb_signaux_min') !== null ? (int) $request->get('nb_signaux_min') : null,
            'has_score'     => filter_var($request->get('has_score', false), FILTER_VALIDATE_BOOLEAN),
            'search'        => trim((string) $request->get('search', '')),
            'page'          => max(1, (int) $request->get('page', 1)),
        ];
    }
}
