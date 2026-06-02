<?php

namespace App\Http\Controllers;

use App\Repository\AnalyticsRepository;
use App\Repository\VendeurRepository;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Carte d'accueil — vue géographique unifiée des 3 couches de la plateforme :
 * opportunités (Module Reprise), vendeurs potentiels (Module Vendeur) et
 * annonces officielles (listings). Page d'accueil de Cimeo (route `/`).
 *
 * Les 3 couches arrivent agrégées par (département × famille) depuis des caches déjà chauds
 * (PATTERNS.md §1/§6) — payloads légers, filtrage secteur/département 100 % côté client.
 * Le drill-down points individuels (zoom ≥ 8) réutilise les endpoints JSON existants
 * (`/api/analytics/companies-map`, `/api/module-vendeur/companies-map`).
 */
class CarteController extends Controller
{
    public function __construct(
        protected AnalyticsRepository $analyticsRepository,
        protected VendeurRepository $vendeurRepository,
    ) {}

    public function index(): Response
    {
        $opportunites = $this->analyticsRepository->getCarteOpportunites();
        $vendeurs     = $this->vendeurRepository->getVendeursByDeptFamille();

        // Liste des familles présentes (libellés NafService communs aux 2 couches) — pour le filtre secteur.
        $familles = $opportunites->pluck('famille')
            ->merge($vendeurs->pluck('famille'))
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();

        return Inertia::render('Carte', [
            'layers' => [
                'opportunites' => $opportunites,
                'vendeurs'     => $vendeurs,
                'annonces'     => $this->vendeurRepository->getCarteAnnonces(),
            ],
            'annoncesItems' => $this->vendeurRepository->getListingsMapItems(),
            'familles'      => $familles,
        ]);
    }
}
