<?php

namespace App\Http\Controllers\ModuleCessions;

use App\Http\Controllers\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use App\Repository\CessionsRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Synthèse Marché (Module Cessions).
 *
 * Tout le calcul et le Cache::remember vivent dans `CessionsRepository`
 * (zéro agrégation dans le
 * controller). Le controller ne fait plus que valider l'année et déléguer.
 * Les caches sont réchauffés hors requête HTTP par `cessions:warm-marche` (après la chaîne de nuit).
 */
class SyntheseController extends Controller
{
    use ApiResponds;

    /** Années acceptées (0 = toutes années confondues). */
    // ⚠️ Plus de liste figée : `taches:enchainer nuit` alimente l'année en cours
    //    → source de vérité unique dans CessionsRepository::selectableYears().

    public function __construct(private CessionsRepository $repository) {}

    /**
     * Page Inertia "Synthèse Marché".
     */
    public function index(Request $request): Response
    {
        $year = $this->resolveYear($request);

        return Inertia::render('ModuleCessions/Synthese', array_merge(
            $this->repository->getSyntheseData($year),
            ['year' => $year],
        ));
    }

    /**
     * KPIs de synthèse — endpoint JSON.
     *
     * GET /api/module-cessions/synthese?year=2025
     */
    public function stats(Request $request): JsonResponse
    {
        return $this->apiSuccess($this->repository->getSyntheseStats($this->resolveYear($request)));
    }

    private function resolveYear(Request $request): int
    {
        $year = (int) $request->get('year', 0);

        return in_array($year, CessionsRepository::selectableYears(), true) ? $year : 0;
    }
}
