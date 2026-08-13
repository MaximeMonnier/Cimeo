<?php

namespace App\Http\Controllers;

use App\Repository\AnalyticsRepository;
use App\Repository\CompanyRepository;
use App\Repository\VendeurRepository;
use App\Services\NafService;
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
     * Volontairement absents (mesurés en base, pas des oublis) :
     *  – vendeurs / `value`   : `valuation_median` renseignée sur 0,7 % des lignes (1 021/152 555)
     *                           → la colonne n'est même plus affichée sur cette couche.
     *  – annonces / `score`   : `vendeur_score` renseigné sur 3 % (10/326) → idem.
     *  – annonces / `staff`   : effectifs connus sur 13/326 annonces.
     *  – `revenue` (CA) sur les 3 couches : la valeur est attachée APRÈS la pagination
     *    (`attachFinancials`, une requête par page) — un tri dessus ne porterait que sur les
     *    15 lignes affichées et mentirait sur le classement global.
     */
    private const SORTABLE = [
        'opportunites' => [
            'name'     => 'name',
            'location' => 'city',
            'sector'   => 'famille',
            'staff'    => 'effectifs',
            'value'    => 'valuation',
            'date'     => 'procedure_date',
            'score'    => 'score',
        ],
        'vendeurs' => [
            'name'     => 'raison_sociale',
            'location' => 'ville',
            'sector'   => 'famille',
            'staff'    => 'effectifs',
            'signals'  => 'nb_signaux',
            'date'     => 'dernier_signal',
            'score'    => 'vendeur_score',
        ],
        'annonces' => [
            'name'     => 'titre',
            'location' => 'commune',
            'sector'   => 'secteur_raw',
            'value'    => 'prix_demande',
            'date'     => 'date_publication',
        ],
    ];

    public function __construct(
        protected AnalyticsRepository $analyticsRepository,
        protected VendeurRepository $vendeurRepository,
        protected CompanyRepository $companyRepository,
        protected NafService $nafService,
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
        // les autres champs sont des colonnes de `companies` (SELECT companies.*) : aucune requête
        // supplémentaire (pas de N+1). `famille` est dérivée du code NAF en PHP (NafService).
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
            'naf_code'      => $c->naf_code,
            'sector'        => $c->naf_code ? $this->nafService->famille((string) $c->naf_code) : null,
            // Date d'entrée en procédure — le critère même du filtre « Fraîcheur » de la page,
            // qui n'était jusqu'ici visible nulle part dans le tableau.
            'date'          => $c->procedure_date?->format('Y-m-d'),
            // `legal_form` est hétérogène selon la source d'enrichissement : libellé lisible
            // (« SAS, société par actions simplifiée ») via l'Annuaire, mais code catégorie
            // juridique INSEE brut (« 5710 ») via SIRENE. Un code nu n'apprend rien au lecteur.
            'legal_form'    => $c->legal_form !== null && ! ctype_digit(trim((string) $c->legal_form))
                ? $c->legal_form
                : null,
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
            'naf_code'  => $r->code_naf,
            'sector'    => $r->famille,
            // Nature des signaux (direction/capital/siege/activite/autre) : jusqu'ici seul le
            // NOMBRE était affiché, alors que c'est la nature qui qualifie l'intention de céder.
            'signal_types' => $r->types_signaux,
            'date'         => $r->dernier_signal,
            'dirigeant'    => $r->nom_dirigeant,
            'dirigeant_role' => $r->fonction_dirigeant,
            'en_dissolution' => (bool) ($r->en_dissolution ?? false),
            'has_listing'    => (bool) ($r->has_active_listing ?? false),
            // Un vendeur potentiel peut être simultanément en procédure collective (817 lignes) :
            // l'information change radicalement la lecture de la ligne.
            'health_status'  => $r->health_status,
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
            // Champs déjà SELECTionnés par getListings() (JOINs companies/valuations existants) et
            // jusqu'ici jetés au mapping : aucune requête supplémentaire.
            'sector'    => $r->secteur_raw !== null ? html_entity_decode((string) $r->secteur_raw, ENT_QUOTES | ENT_HTML5) : null,
            'effectifs' => $r->effectifs !== null ? (int) $r->effectifs : null,
            'valuation' => $r->valuation_median !== null ? (float) $r->valuation_median : null,
            // Fourchette de CA annoncée par le cédant (8 annonces) — distincte du CA comptable
            // attaché par attachFinancials(), qui vient des comptes déposés.
            'ca_min'    => $r->ca_min !== null ? (float) $r->ca_min : null,
            'ca_max'    => $r->ca_max !== null ? (float) $r->ca_max : null,
            'listing_url' => $r->url,
            // Coordonnées de la commune (géocodée par `listings:geocode`) — posées ici plutôt que
            // laissées à attachCoords(), qui ne connaît que `companies` : seules 2 annonces sur 326
            // ont une company géocodée, contre 230 géocodées côté `listings`.
            'lat'      => $r->latitude !== null ? (float) $r->latitude : null,
            'lng'      => $r->longitude !== null ? (float) $r->longitude : null,
        ])->all();

        return $this->wrapTable('annonces', $rows, $result['total'], $result['current_page'], $result['last_page']);
    }

    private function wrapTable(string $tab, array $rows, int $total, int $currentPage, int $lastPage): array
    {
        return [
            'tab'          => $tab,
            'rows'         => $this->attachFinancials($this->attachCoords($rows)),
            'total'        => $total,
            'current_page' => $currentPage,
            'last_page'    => $lastPage,
        ];
    }

    /**
     * Attache le CA du dernier exercice connu (`revenue` + `fiscal_year`) à chaque ligne via son
     * SIREN — une seule requête pour la page, quelle que soit la couche.
     *
     * Source : `financial_data` (INPI + DataInfogreffe). Couverture mesurée : 30,6 % des reprises,
     * marginale sur les vendeurs et les annonces — d'où l'affichage « — » côté front plutôt qu'une
     * colonne masquée (l'absence de comptes déposés est en soi une information).
     *
     * ⚠️ Attaché APRÈS la pagination : la colonne « CA » n'est donc PAS triable (un tri ne porterait
     *    que sur les 15 lignes de la page). Elle est volontairement absente de `SORTABLE`.
     */
    private function attachFinancials(array $rows): array
    {
        $sirens = array_values(array_filter(array_map(fn ($r) => $r['siren'] ?? null, $rows)));

        $financials = empty($sirens)
            ? collect()
            : $this->companyRepository->getLatestFinancialsBySirens($sirens);

        return array_map(function ($r) use ($financials) {
            $f = ! empty($r['siren']) ? $financials->get($r['siren']) : null;
            $r['revenue']     = $f?->revenue !== null ? (float) $f->revenue : null;
            $r['fiscal_year'] = $f?->fiscal_year !== null ? (int) $f->fiscal_year : null;

            return $r;
        }, $rows);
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
            // Ne jamais ÉCRASER des coordonnées déjà posées par la couche : les annonces portent
            // celles de leur commune géocodée (`listings.latitude`), bien mieux couvertes que
            // `companies` sur ce périmètre. Ce helper ne fait que combler les lignes sans coords.
            if (isset($r['lat'], $r['lng'])) {
                return $r;
            }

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
