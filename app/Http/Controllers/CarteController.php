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
 * reprises / Module Reprise (entreprises en procédure), vendeurs potentiels (Module Vendeur) et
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

    /**
     * Colonnes triables du tableau, par couche : clé générique envoyée par le front
     * → clé de tri comprise par le repository de la couche.
     *
     * Whitelist stricte : ces valeurs finissent dans un `orderBy`/`orderByRaw`. Une clé absente
     * de la table d'une couche = colonne non triable pour cette couche (le front grise l'en-tête).
     *
     * Volontairement absent (mesuré, pas un oubli) :
     *  – vendeurs / `value` : `valuation_median` n'est renseignée que sur 0,7 % des lignes
     *                         → trier dessus ne produirait qu'une page de « — ».
     */
    private const SORTABLE = [
        'opportunites' => ['name' => 'name', 'location' => 'city', 'value' => 'valuation', 'score' => 'score'],
        'vendeurs'     => ['name' => 'raison_sociale', 'location' => 'ville', 'score' => 'vendeur_score'],
        'annonces'     => ['name' => 'titre', 'location' => 'commune', 'value' => 'prix_demande', 'score' => 'vendeur_score'],
    ];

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
            'familles'      => $familles,
            // Plans de cession ouverts par département (popup dept « dont X plan de cession ») —
            // léger (~100 entrées), dérivé d'un cache déjà chaud (buildAnnoncesBaseSet).
            'planCessionByDept' => $this->vendeurRepository->getPlanCessionByDept(),
            'tableData'     => Inertia::optional(fn () => $this->buildTableData($request)),
            // Items individuels d'annonces (markers carte au zoom ≥ 8) — lazy : calculés
            // uniquement sur partial reload `only:['annoncesItems']` (déclenché au zoom côté front).
            'annoncesItems' => Inertia::optional(fn () => $this->vendeurRepository->getListingsMapItems()),
        ]);
    }

    /**
     * Liste paginée de la couche active pour le toggle « Tableau ». Réutilise les méthodes repo
     * existantes (filtrées par les mêmes critères que la carte) et normalise les lignes en une
     * shape uniforme {siren, name, location, dept, score, level, url, external?, badge?, lat, lng}
     * + champs d'enrichissement optionnels selon la couche (déjà chargés, aucune requête en plus) :
     *   – reprises : valuation, effectifs, health_status ;
     *   – vendeurs : valuation, effectifs, signals (nb_signaux), age (dirigeant) ;
     *   – annonces : price (prix_demande), date (date_publication), motif (motif_cession).
     */
    private function buildTableData(Request $request): array
    {
        $tab          = in_array($request->get('tab'), ['opportunites', 'vendeurs', 'annonces'], true)
            ? $request->get('tab') : 'opportunites';
        $familles     = $this->cleanArray($request->get('familles', []));
        $departements = $this->cleanArray($request->get('departements', []));
        $nafs         = $this->cleanArray($request->get('naf', []));
        $search       = (string) $request->get('q', '');
        $page         = max(1, (int) $request->get('page', 1));
        // Filtre de fraîcheur (segmented control carte) — 7/30/90/365 jours, null = « Tout ».
        $sinceDays    = \App\Support\Freshness::daysFor($request->get('since_days'));

        // Tri (en-têtes cliquables) : la colonne générique est traduite en clé de tri de la couche.
        // Colonne inconnue/non triable pour cette couche → null = tri par défaut du repository.
        $sortCol      = (string) $request->get('sort', '');
        $sortKey      = self::SORTABLE[$tab][$sortCol] ?? null;
        // Colonne refusée → on retombe ENTIÈREMENT sur le défaut de la couche, direction comprise
        // (sinon un `dir=asc` isolé inverserait silencieusement le tri par défaut).
        $sortDir      = $sortKey !== null && $request->get('dir') === 'asc' ? 'asc' : 'desc';

        $data = match ($tab) {
            'vendeurs' => $this->vendeursTable($familles, $departements, $search, $page, $sinceDays, $sortKey, $sortDir),
            'annonces' => $this->annoncesTable($departements, $search, $page, $sinceDays, $sortKey, $sortDir),
            default    => $this->opportunitesTable($familles, $departements, $search, $nafs, $page, $sinceDays, $sortKey, $sortDir),
        };

        // Renvoyé au front pour afficher l'indicateur ▲▼ sur la bonne colonne (vide si tri par défaut).
        $data['sort'] = $sortKey !== null ? $sortCol : null;
        $data['dir']  = $sortDir;

        return $data;
    }

    /** Normalise un paramètre de filtre multi-valeurs en tableau de chaînes non vides, dédupliqué et borné. */
    private const CLEAN_ARRAY_MAX = 50;

    private function cleanArray(mixed $value): array
    {
        return array_values(array_slice(
            array_unique(array_filter(
                array_map(fn ($v) => trim((string) $v), (array) $value),
                fn ($v) => $v !== '',
            )),
            0,
            self::CLEAN_ARRAY_MAX,
        ));
    }

    private function opportunitesTable(array $familles, array $departements, string $search, array $nafs, int $page, ?int $sinceDays = null, ?string $sortKey = null, string $sortDir = 'desc'): array
    {
        // getPaginatedOpportunities() lit `page` directement sur la requête HTTP (envoyée par router.reload).
        // include_unscored : la couche « Reprises » de la carte est EXHAUSTIVE (toutes les is_target,
        // scorées ou non) → cohérent avec les cercles (AnalyticsRepository::getCarteOpportunites).
        $paginator = $this->companyRepository->getPaginatedOpportunities([
            'famille'             => $familles ?: null,
            'departments'         => $departements ?: null,
            'search'              => $search !== '' ? $search : null,
            'naf_search'          => $nafs ?: null,
            'include_unscored'    => true,
            'since_days'          => $sinceDays,
            'plan_cession_sirens' => $this->vendeurRepository->getPlanCessionSirens(),
        ], $sortKey ?? 'score', $sortDir, self::TABLE_PER_PAGE);

        // valuation / opportunityScore déjà eager-loaded par buildOpportunityQuery (with([...])) —
        // effectifs / health_status sont des colonnes : aucune requête supplémentaire (pas de N+1).
        $rows = collect($paginator->items())->map(fn ($c) => [
            'siren'         => $c->siren,
            'name'          => $c->name,
            'location'      => $c->city,
            'dept'          => $c->postal_code ? $this->extractDept((string) $c->postal_code) : null,
            'score'         => $c->opportunityScore?->score,
            'level'         => $c->opportunityScore?->level,
            'url'           => "/entreprise/{$c->siren}",
            'valuation'     => $c->valuation?->valuation_median !== null ? (float) $c->valuation->valuation_median : null,
            'effectifs'     => $c->effectifs !== null ? (int) $c->effectifs : null,
            'health_status' => $c->health_status,
            'has_plan_cession' => (bool) ($c->has_plan_cession ?? false),
        ])->all();

        return $this->wrapTable('opportunites', $rows, $paginator->total(), $paginator->currentPage(), $paginator->lastPage());
    }

    private function vendeursTable(array $familles, array $departements, string $search, int $page, ?int $sinceDays = null, ?string $sortKey = null, string $sortDir = 'desc'): array
    {
        $paginator = $this->vendeurRepository->getVendeursPotentiels([
            'famille'     => $familles ?: null,
            'departement' => $departements ?: null,
            'search'      => $search !== '' ? $search : null,
            'page'        => $page,
            'since_days'  => $sinceDays,
            // null → le repo retombe sur son défaut (nb_signaux desc, index composite).
            'sort_by'     => $sortKey,
            'sort_dir'    => $sortDir,
        ], self::TABLE_PER_PAGE);

        // Tous les champs proviennent de la table précalculée vendeur_potentiels (getVendeursPotentiels)
        // — déjà chargés dans la ligne, aucune requête supplémentaire.
        $rows = collect($paginator->items())->map(fn ($r) => [
            'siren'     => $r->siren,
            'name'      => $r->raison_sociale,
            // Ville (figée au rebuild depuis companies.city) — `code_postal` est un code
            // DÉPARTEMENT : sans ville, le front affiche le nom du département via `dept`.
            'location'  => $r->ville,
            // Code canonique précalculé (DOM sur 3 car.) — `extractDept(code_postal)` renverrait
            // « 97 » pour tous les DOM (la colonne est un char(2)), donc aucun centroïde côté front.
            'dept'      => $r->departement_carte,
            'score'     => $r->vendeur_score,
            'level'     => $r->vendeur_level,
            'url'       => "/module-vendeur/vendeurs/{$r->siren}",
            'valuation' => $r->valuation_median !== null ? (float) $r->valuation_median : null,
            'effectifs' => $r->effectifs !== null ? (int) $r->effectifs : null,
            'signals'   => $r->nb_signaux !== null ? (int) $r->nb_signaux : null,
            'age'       => $r->age_dirigeant !== null ? (int) $r->age_dirigeant : null,
        ])->all();

        return $this->wrapTable('vendeurs', $rows, $paginator->total(), $paginator->currentPage(), $paginator->lastPage());
    }

    private function annoncesTable(array $departements, string $search, int $page, ?int $sinceDays = null, ?string $sortKey = null, string $sortDir = 'desc'): array
    {
        $result = $this->vendeurRepository->getListings([
            'departement' => $departements ?: null,
            'search'      => $search !== '' ? $search : null,
            'page'        => $page,
            'since_days'  => $sinceDays,
            // null → le repo retombe sur son défaut (date_publication desc).
            'sort_by'     => $sortKey,
            'sort_dir'    => $sortDir,
        ], self::TABLE_PER_PAGE);

        // prix_demande / date_publication / motif_cession sont déjà sélectionnés par getListings()
        // (auparavant jetés au mapping). dept_canonical = code dept canonique (Corse 2a/2b → 20).
        $rows = collect($result['data'])->map(fn ($r) => [
            'siren'    => $r->siren,
            'name'     => html_entity_decode((string) $r->titre, ENT_QUOTES | ENT_HTML5),
            'location' => html_entity_decode((string) ($r->commune ?? $r->departement), ENT_QUOTES | ENT_HTML5),
            'dept'     => $r->dept_canonical,
            'score'    => $r->vendeur_score !== null ? (int) $r->vendeur_score : null,
            'level'    => $r->vendeur_level,
            'url'      => $r->siren ? "/entreprise/{$r->siren}" : $r->url,
            'external' => $r->siren === null,
            'badge'    => $r->source,
            'price'    => $r->prix_demande !== null ? (float) $r->prix_demande : null,
            'date'     => $r->date_publication,
            'motif'    => $r->motif_cession !== null ? html_entity_decode((string) $r->motif_cession, ENT_QUOTES | ENT_HTML5) : null,
        ])->all();

        return $this->wrapTable('annonces', $rows, $result['total'], $result['current_page'], $result['last_page']);
    }

    private function wrapTable(string $tab, array $rows, int $total, int $currentPage, int $lastPage): array
    {
        return [
            'tab'          => $tab,
            'rows'         => $this->attachCoords($rows),
            'total'        => $total,
            'current_page' => $currentPage,
            'last_page'    => $lastPage,
        ];
    }

    /**
     * Attache les coordonnées géocodées (lat/lng) à chaque ligne via leur SIREN — une seule requête
     * sur `companies`. Permet au front de zoomer sur l'emplacement précis de l'entité au clic.
     * lat/lng restent null si l'entreprise n'est pas géocodée (ou annonce sans SIREN).
     */
    private function attachCoords(array $rows): array
    {
        $sirens = array_values(array_filter(array_map(fn ($r) => $r['siren'] ?? null, $rows)));

        $coords = empty($sirens) ? collect() : $this->companyRepository->getCoordsBySirens($sirens);

        return array_map(function ($r) use ($coords) {
            $c = ! empty($r['siren']) ? $coords->get($r['siren']) : null;
            $r['lat'] = $c ? (float) $c->latitude : null;
            $r['lng'] = $c ? (float) $c->longitude : null;

            return $r;
        }, $rows);
    }

    /**
     * Extrait le code département depuis un code postal.
     * Gère les DOM-TOM : codes 97x et 98x → 3 caractères ; métropole → 2 caractères.
     */
    private function extractDept(string $postalCode): ?string
    {
        // Les codes postaux non diffusibles de l'INSEE (`[ND]`, `[NON-DIFFUSIBLE]` — 285 reprises)
        // produisaient un pseudo-département `[N`, absent de `departmentCoordinates` : ni centroïde
        // de repli au clic, ni entrée valide dans le filtre. On renvoie null plutôt qu'un code faux.
        if (! preg_match('/^\d{2}/', $postalCode)) {
            return null;
        }

        $prefix = substr($postalCode, 0, 2);

        return in_array($prefix, ['97', '98'], true)
            ? substr($postalCode, 0, 3)
            : $prefix;
    }
}
