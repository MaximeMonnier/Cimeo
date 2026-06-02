<?php

namespace App\Http\Controllers;

use App\Repository\AnalyticsRepository;
use App\Repository\CompanyRepository;
use App\Repository\VendeurRepository;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Carte d'accueil — vue géographique unifiée des 3 couches de la plateforme :
 * opportunités (Module Reprise), vendeurs potentiels (Module Vendeur) et
 * annonces officielles (listings). Page d'accueil de Cimeo (route `/`).
 *
 * Les 3 couches arrivent agrégées par (département × famille) depuis des caches déjà chauds
 * (PATTERNS.md §1/§6) — payloads légers, filtrage secteur/département 100 % côté client.
 *
 * `tableData` (toggle « Tableau ») est en `Inertia::optional()` : calculé UNIQUEMENT lors d'un
 * partial reload explicite (`only: ['tableData']`) déclenché quand l'utilisateur ouvre le tableau,
 * change de couche, filtre ou pagine — jamais au chargement initial (la carte reste prioritaire).
 */
class CarteController extends Controller
{
    private const TABLE_PER_PAGE = 15;

    public function __construct(
        protected AnalyticsRepository $analyticsRepository,
        protected VendeurRepository $vendeurRepository,
        protected CompanyRepository $companyRepository,
    ) {}

    public function index(Request $request): Response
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
            'tableData'     => Inertia::optional(fn () => $this->buildTableData($request)),
        ]);
    }

    /**
     * Liste paginée de la couche active pour le toggle « Tableau ». Réutilise les méthodes repo
     * existantes (filtrées par les mêmes critères que la carte) et normalise les lignes en une
     * shape uniforme {siren, name, location, score, level, url, external?, badge?}.
     */
    private function buildTableData(Request $request): array
    {
        $tab         = in_array($request->get('tab'), ['opportunites', 'vendeurs', 'annonces'], true)
            ? $request->get('tab') : 'opportunites';
        $famille     = (string) $request->get('famille', '');
        $departement = (string) $request->get('departement', '');
        $search      = (string) $request->get('q', '');
        $page        = max(1, (int) $request->get('page', 1));

        return match ($tab) {
            'vendeurs' => $this->vendeursTable($famille, $departement, $search, $page),
            'annonces' => $this->annoncesTable($departement, $search, $page),
            default    => $this->opportunitesTable($famille, $departement, $search, $page),
        };
    }

    private function opportunitesTable(string $famille, string $departement, string $search, int $page): array
    {
        // getPaginatedOpportunities() lit `page` directement sur la requête HTTP (envoyée par router.reload).
        $paginator = $this->companyRepository->getPaginatedOpportunities([
            'famille'     => $famille !== '' ? $famille : null,
            'departments' => $departement !== '' ? [$departement] : null,
            'search'      => $search !== '' ? $search : null,
        ], 'score', 'desc', self::TABLE_PER_PAGE);

        $rows = collect($paginator->items())->map(fn ($c) => [
            'siren'    => $c->siren,
            'name'     => $c->name,
            'location' => $c->city,
            'score'    => $c->opportunityScore?->score,
            'level'    => $c->opportunityScore?->level,
            'url'      => "/entreprise/{$c->siren}",
        ])->all();

        return $this->wrapTable('opportunites', $rows, $paginator->total(), $paginator->currentPage(), $paginator->lastPage());
    }

    private function vendeursTable(string $famille, string $departement, string $search, int $page): array
    {
        $paginator = $this->vendeurRepository->getVendeursPotentiels([
            'famille'     => $famille !== '' ? $famille : null,
            'departement' => $departement !== '' ? $departement : null,
            'search'      => $search !== '' ? $search : null,
            'page'        => $page,
        ], self::TABLE_PER_PAGE);

        $rows = collect($paginator->items())->map(fn ($r) => [
            'siren'    => $r->siren,
            'name'     => $r->raison_sociale,
            'location' => $r->code_postal,
            'score'    => $r->vendeur_score,
            'level'    => $r->vendeur_level,
            'url'      => "/module-vendeur/vendeurs/{$r->siren}",
        ])->all();

        return $this->wrapTable('vendeurs', $rows, $paginator->total(), $paginator->currentPage(), $paginator->lastPage());
    }

    private function annoncesTable(string $departement, string $search, int $page): array
    {
        $result = $this->vendeurRepository->getListings([
            'departement' => $departement !== '' ? $departement : null,
            'search'      => $search !== '' ? $search : null,
            'page'        => $page,
        ], self::TABLE_PER_PAGE);

        $rows = collect($result['data'])->map(fn ($r) => [
            'siren'    => $r->siren,
            'name'     => $r->titre,
            'location' => $r->commune ?? $r->departement,
            'score'    => $r->vendeur_score !== null ? (int) $r->vendeur_score : null,
            'level'    => $r->vendeur_level,
            'url'      => $r->siren ? "/entreprise/{$r->siren}" : $r->url,
            'external' => $r->siren === null,
            'badge'    => $r->source,
        ])->all();

        return $this->wrapTable('annonces', $rows, $result['total'], $result['current_page'], $result['last_page']);
    }

    private function wrapTable(string $tab, array $rows, int $total, int $currentPage, int $lastPage): array
    {
        return [
            'tab'          => $tab,
            'rows'         => $rows,
            'total'        => $total,
            'current_page' => $currentPage,
            'last_page'    => $lastPage,
        ];
    }
}
