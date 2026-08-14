<?php

namespace App\Http\Controllers\ModuleEntreprisesActives;

use App\Http\Controllers\Controller;
use App\Http\Requests\EntreprisesActivesRequest;
use App\Repository\SireneRepository;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Module « Entreprises actives » — page unique.
 *
 * Affiche le marché actif tel que l'INSEE le publie : les sociétés commerciales
 * en activité, importées du stock SIRENE. Volontairement SANS scoring, sans
 * signal de détection et sans code couleur — ce module ne qualifie rien, il
 * donne à voir.
 *
 * Toutes les données arrivent en props Inertia (ADR-001) ; les changements de
 * filtre passent par `router.visit()` avec `only: [...]` côté front.
 */
class EntreprisesActivesController extends Controller
{
    public function __construct(private SireneRepository $repository) {}

    public function index(EntreprisesActivesRequest $request): Response
    {
        $filters = $request->filters();

        return Inertia::render('ModuleEntreprisesActives/Index', [
            'entreprises' => $this->repository->getEntreprisesActives(
                $filters,
                (int) $request->input('per_page', 25),
                (int) $request->input('page', 1),
            ),
            'filters'      => $filters,
            'familles'     => $this->repository->getDistinctFamilles(),
            'departements' => $this->repository->getDistinctDepartements(),
            'derniere_maj' => $this->repository->getDerniereMiseAJour(),
        ]);
    }
}
