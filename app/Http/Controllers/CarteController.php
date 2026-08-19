<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ApiResponds;
use App\Http\Controllers\Concerns\HandlesVisitorCookie;
use App\Http\Controllers\Concerns\StreamsCsv;
use App\Models\SavedSearch;
use App\Repository\AnalyticsRepository;
use App\Repository\CompanyRepository;
use App\Repository\SireneRepository;
use App\Repository\VendeurRepository;
use App\Services\NafService;
use App\Support\AgeDirigeant;
use App\Support\CacheKeys;
use App\Support\PappersUrl;
use App\Support\RoleDirigeant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Carte d'accueil (`/`) — vue géographique unifiée des 3 couches : reprises (Module Reprise),
 * vendeurs potentiels (Module Vendeur) et annonces officielles (listings).
 *
 * Les 3 couches arrivent agrégées par (département × famille) depuis des caches déjà chauds ;
 * le filtrage secteur/département se fait côté client.
 *
 * `tableData` est en `Inertia::optional()` : calculé uniquement sur partial reload explicite
 * (`only: ['tableData']`), jamais au chargement initial — la carte reste prioritaire.
 */
class CarteController extends Controller
{
    use ApiResponds;
    use HandlesVisitorCookie;
    use StreamsCsv;

    private const TABLE_PER_PAGE = 15;

    /**
     * Plafond de l'export CSV — toutes couches confondues. Le tableau, lui, est borné par
     * `MERGE_MAX_ROWS` (profondeur de fusion) : ce sont deux limites distinctes.
     *
     * ⚠️ C'est une borne de TEMPS, pas de mémoire (le streaming garde 45 Mo quel que soit le
     * volume). Mesuré sur le Marché : 10 000 → 4,2 s · 25 000 → 10,7 s · 50 000 → 30,6 s — le coût
     * croît plus vite que le volume (`OFFSET` profonds), et 30 s frôle les délais php-fpm/nginx.
     * Le relever suppose de traiter la pagination profonde d'abord.
     */
    private const EXPORT_MAX_ROWS = 25000;

    /**
     * Lot de streaming — la mémoire reste plate quel que soit le plafond (php-fpm prod : 128 Mo).
     *
     * ⚠️ La taille du lot arbitre entre mémoire et `OFFSET` profonds, et les deux comptent :
     * mesuré sur 10 000 lignes, un lot de 500 met le Marché à **15,3 s** (offsets cumulés
     * 95 000 lignes) et un lot de 2 000 fait grimper les reprises à **48 Mo** (modèles Eloquent).
     * 1 000 tient les deux : Marché 2,5 s, reprises +26 Mo.
     */
    private const EXPORT_CHUNK = 1000;

    private const EXPORT_LAYER_LABELS = [
        'opportunites'     => 'Reprise',
        'vendeurs'         => 'Vendeur potentiel',
        'annonces'         => 'Annonce',
        self::MARKET_LAYER => 'Marché',
    ];

    /** Colonnes de l'export — l'ordre fait foi, `exportRow()` le suit. */
    private const EXPORT_HEADER = [
        'Catégorie', 'SIREN', 'Nom', 'Code postal', 'Département', 'Ville', 'Code NAF', 'Secteur',
        'Effectifs', 'Dirigeant', 'Fonction dirigeant', 'Âge dirigeant', 'Téléphone', 'Email',
        'Date', 'CA (€)', 'Exercice', 'Score', 'Lien fiche', 'Fiche Pappers',
    ];

    /**
     * Tailles de page proposées par le sélecteur du tableau. Whitelist stricte — la valeur finit
     * dans un `LIMIT` et dimensionne le travail de la fusion. Toute autre valeur retombe sur 15.
     */
    private const TABLE_PER_PAGE_OPTIONS = [15, 50, 100];

    /**
     * Les 3 couches FUSIONNABLES, dans l'ordre d'affichage. Source de vérité du paramètre `tabs[]`
     * pour tout ce qui se mélange dans une même liste (`mergedRows`, `comesFirst`).
     *
     * ⚠️ La source « Marché » (`MARKET_LAYER`) n'y figure pas, et ce n'est pas un oubli — voir sa
     * propre constante.
     */
    private const LAYERS = ['opportunites', 'vendeurs', 'annonces'];

    /**
     * Source « Marché » — le stock SIRENE (`sirene_entreprises`, 4,3 M de sociétés actives).
     * Répond à « qui d'autre est là », pas à « quoi reprendre » : c'est un décor, pas une piste.
     *
     * ⚠️ **Volontairement HORS de `LAYERS`, et EXCLUSIVE.** Demandée dans `tabs[]`, elle est la
     * seule listée. Trois raisons, dans l'ordre où elles mordent :
     *   1. **volume** — 4,3 M contre 188 k pour les trois autres réunies : sur n'importe quel tri
     *      partagé elle occupe la totalité des premières pages et rend les opportunités
     *      introuvables ;
     *   2. **doublons** — une société active peut être simultanément vendeur potentiel ; les trois
     *      couches historiques, elles, ne se recoupent pas ;
     *   3. **date** — sa seule date est la CRÉATION de l'entreprise, quand les autres portent un
     *      événement (procédure, dernier signal, publication). Les trier ensemble sur `date`
     *      compare deux choses différentes.
     *
     * La tenir hors de `LAYERS` rend cette exclusivité STRUCTURELLE : ni la fusion multi-couches,
     * ni les agrégats de la carte ne peuvent la voir, même par accident.
     */
    private const MARKET_LAYER = 'actives';

    /** Toutes les catégories que le tableau sait compter — les 3 fusionnables + le marché. */
    private const TABLE_SOURCES = ['opportunites', 'vendeurs', 'annonces', self::MARKET_LAYER];

    /**
     * Plafond de plausibilité d'un effectif. L'effectif n'est jamais un décompte réel : il dérive
     * de la TRANCHE INSEE, dont la valeur la plus haute est 10 000. Au-dessus, la valeur est
     * corrompue — 24 reprises portaient `250 001` (dont une boulangerie) et occupaient la première
     * page du tri décroissant. ⚠️ À rejouer en prod :
     * `UPDATE companies SET effectifs = 0 WHERE effectifs > 10000`.
     */
    private const MAX_PLAUSIBLE_EFFECTIFS = 10000;

    /**
     * Profondeur maximale de la vue fusionnée, en LIGNES remontées par couche (cf. `mergedRows`).
     * ⚠️ En lignes et non en pages : à la page P chaque couche remonte `P × perPage` lignes, donc
     * un plafond en pages donnerait trois budgets différents selon le sélecteur (à 100/page,
     * 200 pages = 20 000 lignes/couche). En lignes le budget est constant : 200 pages à 15,
     * 60 à 50, 30 à 100.
     */
    private const MERGE_MAX_ROWS = 3000;

    /** Tri par défaut de la vue fusionnée : la date est le seul critère renseigné à 100 % partout. */
    private const MERGED_DEFAULT_SORT = 'date';

    /**
     * Critères de tri utilisables quand PLUSIEURS couches sont affichées : uniquement ceux
     * présents dans les trois, sinon une partie de la liste serait ordonnée au hasard.
     * Absents (mais dans `SORTABLE` en mono-couche) : `staff` et `signals`, sans équivalent
     * sur les annonces.
     */
    private const MERGED_SORTABLE = [
        'name'     => ['opportunites' => 'name', 'vendeurs' => 'raison_sociale', 'annonces' => 'titre'],
        'location' => ['opportunites' => 'city', 'vendeurs' => 'ville', 'annonces' => 'commune'],
        'sector'   => ['opportunites' => 'famille', 'vendeurs' => 'famille', 'annonces' => 'secteur_raw'],
        'value'    => ['opportunites' => 'valuation', 'vendeurs' => 'valuation', 'annonces' => 'prix_demande'],
        'date'     => ['opportunites' => 'procedure_date', 'vendeurs' => 'dernier_signal', 'annonces' => 'date_publication'],
        'score'    => ['opportunites' => 'score', 'vendeurs' => 'vendeur_score', 'annonces' => 'vendeur_score'],
    ];

    /**
     * Colonnes triables par couche : clé générique du front → clé de tri du repository.
     * Whitelist stricte (ces valeurs finissent dans un `orderBy`) ; une clé absente = colonne
     * non triable pour cette couche, le front grise l'en-tête.
     *
     * Absences volontaires, justifiées par la couverture réelle de la donnée :
     *  – vendeurs / `value`  : `valuation_median` renseignée sur 0,7 % des lignes ;
     *  – annonces / `score`  : `vendeur_score` sur 3 % ;
     *  – annonces / `staff`  : effectifs connus sur 22 lignes sur 501 ;
     *  – annonces / `sector` : `secteur_raw` NULL sur tous les JAL et Greffe, et recopie le titre
     *    sur 90 des 107 Transentreprise. ⚠️ La clé reste dans `MERGED_SORTABLE` : en vue fusionnée
     *    les annonces doivent s'ordonner sur *quelque chose*, c'est ce qui garde le k-way merge
     *    aligné sur l'ORDER BY SQL (cf. `sortValue()`) ;
     *  – `revenue` sur les 3 couches : attaché APRÈS la pagination (`attachFinancials`), un tri
     *    ne porterait que sur les lignes affichées.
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
            'value'    => 'prix_demande',
            'date'     => 'date_publication',
        ],
        // Marché (SIRENE). Absences volontaires : `value` et `score` — le stock est un registre
        // d'IDENTITÉ, il ne porte ni valorisation ni score (une colonne « — » sur 4,3 M de lignes).
        // ⚠️ Doit rester le miroir de `SireneRepository::SORTABLE` : un tri accepté ici mais absent
        // là-bas retomberait silencieusement sur le tri par défaut.
        self::MARKET_LAYER => [
            'name'     => 'raison_sociale',
            'location' => 'ville',
            'sector'   => 'famille',
            'staff'    => 'effectif_approx',
            'date'     => 'date_creation',
        ],
    ];

    public function __construct(
        protected AnalyticsRepository $analyticsRepository,
        protected VendeurRepository $vendeurRepository,
        protected CompanyRepository $companyRepository,
        protected SireneRepository $sireneRepository,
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
            // Date de la donnée la plus récente de chaque couche, affichée sous le filtre
            // « Fraîcheur ». Les trois n'avancent pas au même rythme : sans cette indication,
            // « 30 derniers jours » peut sembler cassé alors que la couche est simplement en
            // attente de son prochain scan (reprises) ou de son prochain rebuild (vendeurs).
            'freshness'     => [
                'opportunites' => $this->analyticsRepository->getCarteOpportunitesMaxDate(),
            ] + $this->vendeurRepository->getCarteMaxDates(),
            // Plans de cession ouverts par département (popup dept « dont X plan de cession ») —
            // léger (~100 entrées), dérivé d'un cache déjà chaud (buildAnnoncesBaseSet).
            'planCessionByDept' => $this->vendeurRepository->getPlanCessionByDept(),
            // Recherches enregistrées du visiteur (barre de filtres). Donnée PER-VISITEUR :
            // hors cache, comme l'injection `is_favorite` d'`AnalyticsController` — la mettre
            // dans les agrégats réchauffés par `carte:warm` la partagerait entre tous.
            // ⚠️ `peekVisitorId()` et non `getVisitorId()` : une simple lecture de page ne doit
            // pas poser de cookie à qui n'a jamais rien enregistré (il l'est au premier écrit).
            'savedSearches' => $this->savedSearches(),
            'tableData'     => Inertia::optional(fn () => $this->buildTableData($request)),
            // Items individuels d'annonces (markers carte au zoom ≥ 8) — lazy : calculés
            // uniquement sur partial reload `only:['annoncesItems']` (déclenché au zoom côté front).
            'annoncesItems' => Inertia::optional(fn () => $this->vendeurRepository->getListingsMapItems()),
        ]);
    }

    /**
     * Recherches enregistrées du visiteur — jeux de filtres nommés, rejouables en un clic.
     *
     * Requête simple (pas de join, pas de tri par relation) : elle reste ici plutôt que dans un
     * repository, exception explicitement prévue par `PATTERNS.md §1`.
     *
     * Coût mesuré : ~1 ms (`WHERE session_id` indexé, quelques lignes par visiteur, plafonnées à
     * 50 par `SavedSearchController::MAX_PER_VISITOR`). Tri par nom et non par date : le menu est
     * une liste qu'on parcourt des yeux, pas un fil d'actualité.
     *
     * @return array<int, array<string, mixed>>
     */
    private function savedSearches(): array
    {
        $visitorId = $this->peekVisitorId();

        if ($visitorId === null) {
            return [];
        }

        return SavedSearch::where('session_id', $visitorId)
            ->orderBy('name')
            ->get(['id', 'name', 'query', 'updated_at'])
            ->toArray();
    }

    /**
     * Export CSV de la sélection courante du tableau — mêmes couches, mêmes filtres, même tri que
     * l'écran (`tableOptions()` est la source commune).
     *
     * ⚠️ Les couches sont écrites l'une APRÈS l'autre, pas entrelacées comme à l'écran : reproduire
     * le k-way merge imposerait de tenir `EXPORT_MAX_ROWS × nb_couches` lignes en mémoire, alors que
     * php-fpm tourne à 128 Mo en prod (CLAUDE.md §9 Infra). La colonne « Catégorie » rend le
     * groupement lisible, et un CSV se retrie dans le tableur.
     */
    public function exportCsv(Request $request): StreamedResponse|JsonResponse
    {
        ['tabs' => $tabs, 'filters' => $filters, 'sortCol' => $sortCol, 'asc' => $asc] = $this->tableOptions($request);

        // Le Marché s'AJOUTE aux couches cochées ici, alors qu'il les remplace dans le tableau.
        // C'est possible parce que l'export écrit les couches l'une après l'autre : il n'y a ni
        // fusion ni tri commun où son volume et sa date de création fausseraient tout (cf.
        // MARKET_LAYER). L'exclusivité du TABLEAU, elle, ne bouge pas.
        if ($request->boolean('with_market')
            && ! in_array(self::MARKET_LAYER, $tabs, true)
            && ! $this->excludesActives($filters)) {
            $tabs[] = self::MARKET_LAYER;
        }

        // Comptage AVANT de streamer : une fois les en-têtes HTTP partis, on ne peut plus refuser
        // — le navigateur aurait déjà un fichier tronqué en main. Le coût (~1 requête par couche)
        // est acceptable ici, l'export étant une action ponctuelle et explicite.
        $total = 0;
        foreach ($tabs as $tab) {
            $total += $this->layerCount($tab, $filters);
        }

        if ($total > self::EXPORT_MAX_ROWS) {
            // ⚠️ Le message ne répète pas « Export impossible » : le front l'affiche déjà en titre
            // de la notification, et le lire deux fois donne l'impression d'un bug.
            return $this->apiError(sprintf(
                'Votre sélection compte %s lignes, pour un maximum de %s. Affinez les filtres (secteur, département, fraîcheur) ou décochez une catégorie.',
                number_format($total, 0, ',', ' '),
                number_format(self::EXPORT_MAX_ROWS, 0, ',', ' '),
            ), 422);
        }

        if ($total === 0) {
            return $this->apiError('Aucune ligne à exporter : la sélection est vide.', 422);
        }

        return $this->streamCsv('recherche_cimeo', self::EXPORT_HEADER, function (callable $emit) use ($tabs, $filters, $sortCol, $asc) {
            $written = 0;

            foreach ($tabs as $tab) {
                $sortKey = self::SORTABLE[$tab][$sortCol] ?? null;
                $sortDir = $sortKey !== null && $asc ? 'asc' : 'desc';
                $page    = 1;

                do {
                    $data = $this->layerRows($tab, $filters + [
                        'page'    => $page,
                        'perPage' => self::EXPORT_CHUNK,
                        'sortKey' => $sortKey,
                        'sortDir' => $sortDir,
                    ]);

                    // Le Marché n'est pas enrichi — même raison qu'à l'écran (SIRENE ne porte aucun
                    // dirigeant, 5,3 % de ses SIREN existent dans `companies`).
                    $rows = $tab === self::MARKET_LAYER
                        ? $data['rows']
                        : $this->enrichRows($data['rows'], $filters);

                    foreach ($rows as $row) {
                        if ($written >= self::EXPORT_MAX_ROWS) {
                            return;
                        }
                        $emit($this->exportRow($row, $tab));
                        $written++;
                    }

                    $page++;
                } while (! empty($data['rows']) && $page <= $data['last_page']);
            }
        });
    }

    /**
     * Une ligne de tableau → les colonnes de `EXPORT_HEADER`.
     *
     * ⚠️ `effectifs = 0` signifie « non renseigné » (§8.5) : exporté vide, jamais `0`.
     * Téléphone et email sont vides partout — aucune source branchée n'en publie (colonnes
     * réservées pour le jour où l'une le fera).
     *
     * @param  array<string, mixed>  $row
     * @return array<int, string|int|float|null>
     */
    private function exportRow(array $row, string $layer): array
    {
        $effectifs = $row['effectifs'] ?? null;
        $sector    = $row['sector'] ?? null;

        return [
            self::EXPORT_LAYER_LABELS[$layer] ?? $layer,
            $row['siren'] ?? '',
            $row['name'] ?? '',
            $row['postal_code'] ?? '',
            $row['dept'] ?? '',
            $row['location'] ?? '',
            $row['naf_code'] ?? '',
            // Les annonces portent un secteur en TEXTE LIBRE (`secteur_raw`), pas un slug de famille.
            $sector !== null && $layer !== 'annonces' ? $this->nafService->familleLabel((string) $sector) : ($sector ?? ''),
            $effectifs > 0 ? (int) $effectifs : '',
            $row['dirigeant'] ?? '',
            $row['dirigeant_role'] ?? '',
            $row['age'] ?? '',
            '',   // Téléphone — réservée
            '',   // Email — réservée
            $row['date'] ?? '',
            $row['revenue'] ?? '',
            $row['fiscal_year'] ?? '',
            $row['score'] ?? '',
            $row['url'] ?? '',
            // Vide sur les annonces sans SIREN résolu (Transentreprise : 0 %) — il n'y a rien à
            // pointer, et un lien mort vaut moins qu'une case vide.
            PappersUrl::forSiren($row['siren'] ?? null) ?? '',
        ];
    }

    /**
     * Lecture des paramètres du tableau — vocabulaire des filtres écrit UNE SEULE FOIS, partagé par
     * l'affichage (`buildTableData`) et l'export CSV (`exportCsv`). Miroir de `filterParams` côté
     * front, qui joue le même rôle de source unique.
     *
     * @return array{tabs: string[], filters: array<string, mixed>, page: int, perPage: int, sortCol: string, asc: bool}
     */
    private function tableOptions(Request $request): array
    {
        $requested = $this->cleanArray($request->get('tabs', $request->get('tab', [])));

        if (in_array(self::MARKET_LAYER, $requested, true)) {
            // Le marché est EXCLUSIF (cf. MARKET_LAYER) : demandé, il est seul listé — même si des
            // couches fusionnables l'accompagnent dans le paramètre.
            $tabs = [self::MARKET_LAYER];
        } else {
            $tabs = array_values(array_intersect(self::LAYERS, $requested));
            if (empty($tabs)) {
                // ⚠️ Paramètre ABSENT → les trois couches. Paramètre PRÉSENT mais sans couche valide
                // → aucune (le front envoie une sentinelle quand tout est décoché). Les compteurs des
                // chips restent calculés dans les deux cas.
                $tabs = empty($requested) ? self::LAYERS : [];
            }
        }

        $familles     = $this->nafService->resolveFamilles($this->cleanArray($request->get('familles', [])));
        $departements = $this->cleanArray($request->get('departements', []));
        $nafs         = $this->cleanArray($request->get('naf', []));
        $search       = (string) $request->get('q', '');
        $page         = max(1, (int) $request->get('page', 1));
        $perPage      = (int) $request->get('per_page', self::TABLE_PER_PAGE);
        if (! in_array($perPage, self::TABLE_PER_PAGE_OPTIONS, true)) {
            $perPage = self::TABLE_PER_PAGE;
        }
        // Filtre de fraîcheur (segmented control carte) — 7/30/90/365 jours, null = « Tout ».
        $sinceDays    = \App\Support\Freshness::daysFor($request->get('since_days'));
        // Tranche d'effectifs — bornes libres (le front propose des tranches, mais rien ici n'en
        // dépend). null = pas de borne. ⚠️ Le front envoie toujours un minimum ≥ 1 : `effectifs = 0`
        // signifie « non renseigné » (19 351 reprises, 71 % des vendeurs), pas « aucun salarié ».
        $effMin       = $this->positiveIntOrNull($request->get('eff_min'));
        $effMax       = $this->positiveIntOrNull($request->get('eff_max'));
        // Tranche d'âge du dirigeant — bornes libres (le front propose des tranches). Bornées à la
        // plausibilité : une borne hors [18, 110] ne décrit personne et n'a donc pas à être posée.
        $ageMin       = $this->ageBoundOrNull($request->get('age_min'));
        $ageMax       = $this->ageBoundOrNull($request->get('age_max'));

        $filters = compact('familles', 'departements', 'nafs', 'search', 'sinceDays', 'effMin', 'effMax', 'ageMin', 'ageMax');

        return [
            'tabs'    => array_values(array_diff($tabs, $this->excludedLayers($filters))),
            'filters' => $filters,
            'page'    => $page,
            'perPage' => $perPage,
            'sortCol' => (string) $request->get('sort', ''),
            'asc'     => $request->get('dir') === 'asc',
        ];
    }

    /**
     * Liste paginée de la couche active pour le toggle « Tableau ». Réutilise les méthodes repo
     * existantes (filtrées par les mêmes critères que la carte) et normalise les lignes en une
     * shape uniforme {siren, name, location, dept, score, level, url, external?, badge?, lat, lng}
     * + champs d'enrichissement optionnels selon la couche (déjà chargés, aucune requête en plus) :
     *   – reprises : valuation, effectifs, health_status ;
     *   – vendeurs : valuation, effectifs, signals (nb_signaux), age (dirigeant) ;
     *   – annonces : price (prix_demande), date (date_publication), motif (motif_cession).
     *
     * `dirigeant` / `dirigeant_role` / `age` sont complétés pour les lignes qui n'en portent pas
     * (reprises) par `attachDirigeants()` — une requête par page.
     */
    private function buildTableData(Request $request): array
    {
        ['tabs' => $tabs, 'filters' => $filters, 'page' => $page, 'perPage' => $perPage,
            'sortCol' => $sortCol, 'asc' => $asc] = $this->tableOptions($request);

        // Aucune case cochée : rien à lister, mais les compteurs restent calculés (voir plus bas).
        if (empty($tabs)) {
            $data = ['tab' => null, 'rows' => [], 'total' => 0, 'current_page' => 1, 'last_page' => 1, 'per_page' => $perPage, 'sort' => null, 'dir' => 'desc'];
        }
        // Une seule couche cochée → vue détaillée : colonnes propres à la couche, tri et pagination
        // servis directement par son repository (chemin historique, le plus riche).
        // Plusieurs couches → liste fusionnée : colonnes communes et tri sur un critère partagé.
        elseif (count($tabs) === 1) {
            $tab = $tabs[0];
            // La colonne générique est traduite en clé de tri de la couche. Colonne inconnue ou non
            // triable pour cette couche → null = tri par défaut du repository, direction comprise
            // (sinon un `dir=asc` isolé inverserait silencieusement ce tri par défaut).
            $sortKey = self::SORTABLE[$tab][$sortCol] ?? null;
            $sortDir = $sortKey !== null && $asc ? 'asc' : 'desc';

            $data = $this->layerRows($tab, $filters
                + ['page' => $page, 'perPage' => $perPage, 'sortKey' => $sortKey, 'sortDir' => $sortDir]);

            // ⚠️ Le Marché n'est PAS enrichi, et c'est délibéré. `enrichRows()` attache le CA, le
            // dirigeant et les coordonnées : aucun des trois n'est affiché sur cette vue (colonnes
            // propres au stock SIRENE) ni exploité (le marché n'a pas de couche carte, donc pas de
            // drill-down qui zoomerait sur un point). Mesuré au QueryLog : 5 requêtes par page dont
            // 3 pour rien. Les couvertures achèveraient de les rendre inutiles — 5,3 % seulement des
            // 4,3 M de SIREN du marché existent dans `companies`.
            if ($tab !== self::MARKET_LAYER) {
                $data['rows'] = $this->enrichRows($data['rows'], $filters);
            }

            $data['sort'] = $sortKey !== null ? $sortCol : null;
            $data['dir']  = $sortDir;
        } else {
            $sortKey = isset(self::MERGED_SORTABLE[$sortCol]) ? $sortCol : self::MERGED_DEFAULT_SORT;
            $sortDir = isset(self::MERGED_SORTABLE[$sortCol]) && $asc ? 'asc' : 'desc';

            $data         = $this->mergedRows($tabs, $filters
                + ['page' => $page, 'perPage' => $perPage, 'sortKey' => $sortKey, 'sortDir' => $sortDir]);
            $data['sort'] = $sortKey;
            $data['dir']  = $sortDir;
        }

        // `tabs` porte les catégories RÉELLEMENT listées : le front y lit l'exclusion des annonces
        // (il applique la même règle avant d'émettre la requête, pour pouvoir l'expliquer sans
        // attendre la réponse) — pas besoin d'un drapeau dédié en plus.
        $data['tabs'] = $tabs;

        // Compteurs des cases à cocher — demandés explicitement par la vue Tableau. Le drill-down
        // de la carte passe par le même endpoint mais affiche, lui, les compteurs déjà en props
        // (entités localisables) : les calculer à chaque clic sur un cercle serait deux requêtes
        // pour rien.
        if ($request->boolean('counts')) {
            $data['counts'] = $this->layerCounts($filters, $data);
        }

        return $data;
    }

    /**
     * Nombre de résultats de CHAQUE catégorie pour les filtres courants — affiché sur les cases à
     * cocher, pour que l'utilisateur voie ce que chaque catégorie apporterait avant de la cocher.
     *
     * Les catégories déjà affichées ne sont pas recomptées (leur total vient du rendu) ; les autres
     * coûtent une requête de comptage chacune, demandée avec `perPage = 1`.
     *
     * ⚠️ Ces compteurs diffèrent de ceux des chips en vue CARTE, et c'est normal : la carte compte
     *    les entités localisables (celles qui ont un département), le tableau les liste toutes, et
     *    lui seul applique la recherche texte et les codes NAF.
     */
    private function layerCounts(array $filters, array $data): array
    {
        $known = [];
        if (($data['tab'] ?? null) !== null) {
            $known[$data['tab']] = $data['total'];   // vue mono-couche
        }
        $known += $data['counts'] ?? [];             // vue fusionnée : totaux déjà calculés

        // Catégories hors périmètre : compteur à 0, pas leur total non filtré.
        // ⚠️ La règle vient de `excludedLayers()`, JAMAIS d'une condition recopiée ici : les deux
        // copies ont déjà divergé (le filtre effectifs manquait de ce côté) et la case annonçait
        // 488 lignes sur une catégorie déjà retirée de `tabs`.
        $excluded = $this->excludedLayers($filters);

        $counts = [];
        foreach (self::TABLE_SOURCES as $layer) {
            if (in_array($layer, $excluded, true)) {
                $counts[$layer] = 0;

                continue;
            }

            if (isset($known[$layer])) {
                $counts[$layer] = $known[$layer];

                continue;
            }

            // Une catégorie dont le comptage coûterait trop cher n'est simplement PAS renvoyée —
            // le front n'affiche alors aucun nombre sur sa case, comme avant la première réponse.
            // Mieux vaut pas de compteur qu'une page qui rame à chaque frappe.
            if ($this->skipsCount($layer, $filters)) {
                continue;
            }

            $counts[$layer] = $this->layerCount($layer, $filters);
        }

        return $counts;
    }

    /**
     * Faut-il renoncer à compter cette catégorie pour les filtres courants ?
     *
     * ⚠️ Un seul cas aujourd'hui : le **Marché sous recherche texte**. Son comptage est un
     * `COUNT(*) … LIKE '%…%'` sur 4,3 M de lignes (~1,2 s), et chaque préfixe frappé est une clé de
     * cache INÉDITE — le cache ne protège donc de rien pendant la saisie. Mesuré à la frappe
     * débouncée : **2 426 / 2 259 / 2 315 / 2 281 ms** contre **519 ms** une fois la clé chaude,
     * soit la vue par défaut de la page 4,4× plus lente tant qu'on tape.
     *
     * Ce n'est pas qu'un arbitrage de performance : « la taille du marché » a un sens pour un
     * PÉRIMÈTRE (secteur × département × effectif), pas pour le mot « boulangerie ». Les compteurs
     * de périmètre, eux, restent calculés — 150 à 350 ms, puis cachés 24 h.
     *
     * ⚠️ Ne s'applique qu'aux catégories NON affichées : celle qui est rendue tire son total du
     *    rendu (`$known`), sans requête. Chercher un nom dans le Marché affiche donc bien son total.
     */
    private function skipsCount(string $layer, array $filters): bool
    {
        return $layer === self::MARKET_LAYER && ($filters['search'] ?? '') !== '';
    }

    /** Total d'une catégorie pour les filtres courants, sans pagination ni tri. */
    private function layerCount(string $layer, array $filters): int
    {
        // Marché : le comptage porte sur 4,3 M de lignes — 150-350 ms filtré, ~1,2 s en recherche
        // texte. Or les compteurs sont redemandés à CHAQUE frappe débouncée, y compris quand la
        // source est décochée. Le stock ne bougeant qu'à l'import mensuel, un même périmètre n'est
        // compté qu'une fois par jour (TTL 24 h, clé = md5 du jeu de filtres).
        if ($layer === self::MARKET_LAYER) {
            $activesFilters = $this->activesFilters($filters);

            return Cache::remember(
                CacheKeys::carteActivesCount($activesFilters),
                CacheKeys::ENTREPRISES_ACTIVES_TTL,
                fn () => $this->sireneRepository->getEntreprisesActives($activesFilters, 1, 1)->total(),
            );
        }

        // Les reprises passent par une méthode de comptage dédiée : les faire paginer sur une ligne
        // paierait leur tri complet (LEFT JOIN scores + filesort sur 35 000 lignes) — 327 ms contre
        // 26 ms. Les deux autres catégories comptent en moins de 80 ms, une page de 1 suffit.
        if ($layer === 'opportunites') {
            return $this->companyRepository->countOpportunities([
                'famille'          => $filters['familles'] ?: null,
                'departments'      => $filters['departements'] ?: null,
                'search'           => $filters['search'] !== '' ? $filters['search'] : null,
                'naf_search'       => $filters['nafs'] ?: null,
                'include_unscored' => true,
                'since_days'       => $filters['sinceDays'],
                'effectifs_min'    => $filters['effMin'],
                'effectifs_max'    => $filters['effMax'],
                'age_min'          => $filters['ageMin'],
                'age_max'          => $filters['ageMax'],
            ]);
        }

        return $this->layerRows($layer, $filters + [
            'page'    => 1,
            'perPage' => 1,
            'sortKey' => null,
            'sortDir' => 'desc',
        ])['total'];
    }

    /**
     * Lignes d'UNE couche, paginées par son propre repository (tri SQL, pas de fusion).
     * Sert la vue mono-couche ET chaque source de la fusion (avec une pagination élargie).
     *
     * `$o` = les filtres de `buildTableData` + `page`/`perPage`/`sortKey`/`sortDir`. Passé tel quel
     * aux trois constructeurs de table : leurs signatures positionnelles atteignaient 11 paramètres
     * et chaque nouveau filtre en ajoutait deux (`eff_min`/`eff_max`, puis `age_min`/`age_max`), sur
     * trois méthodes et autant d'appels — illisible et propice aux arguments décalés.
     */
    private function layerRows(string $tab, array $o): array
    {
        return match ($tab) {
            'vendeurs'         => $this->vendeursTable($o),
            'annonces'         => $this->annoncesTable($o),
            self::MARKET_LAYER => $this->activesTable($o),
            default            => $this->opportunitesTable($o),
        };
    }

    /**
     * Liste fusionnée des couches cochées — une seule liste triée et paginée, toutes catégories
     * mélangées (chaque ligne porte son `layer`).
     *
     * Pagination par fusion PHP (même stratégie que `ModuleCessions\EntreprisesController`) plutôt
     * qu'un `UNION` SQL sur 3 sources hétérogènes : chaque couche remonte ses `offset + perPage`
     * premières lignes déjà triées par son index, la fusion se fait en mémoire.
     *
     * ⚠️ Coût croissant avec la profondeur (`P × perPage` lignes par couche), d'où `MERGE_MAX_ROWS`.
     */
    private function mergedRows(array $tabs, array $o): array
    {
        $perPage = $o['perPage'];
        // Budget de travail constant quelle que soit la taille de page (cf. MERGE_MAX_ROWS).
        $maxPage = max(1, intdiv(self::MERGE_MAX_ROWS, $perPage));
        $page    = min($o['page'], $maxPage);
        $need    = $page * $perPage;

        $lists  = [];
        $counts = [];
        $total  = 0;

        foreach ($tabs as $tab) {
            // Chaque couche trie sur SA colonne correspondant au critère commun (`date` →
            // procedure_date / dernier_signal / date_publication).
            // ⚠️ `array_merge` et non `+` : l'union de tableaux garde la valeur de GAUCHE, donc
            // `$o + [...]` laisserait le critère commun comme clé de tri et le repository
            // recevrait une colonne absente de sa table.
            $data = $this->layerRows($tab, array_merge($o, [
                'page'    => 1,
                'perPage' => $need,
                'sortKey' => self::MERGED_SORTABLE[$o['sortKey']][$tab] ?? null,
            ]));

            $total          += $data['total'];
            $counts[$tab]    = $data['total'];   // réutilisé par layerCounts (compteurs des chips)
            $lists[$tab]     = array_map(
                fn ($r) => $r + ['layer' => $tab],
                array_values($data['rows']),
            );
        }

        $rows     = $this->mergeSorted($lists, $o['sortKey'], $o['sortDir']);
        $lastPage = min((int) ceil(max($total, 1) / $perPage), $maxPage);

        return [
            // Enrichissement APRÈS le découpage : seules les lignes affichées coûtent des lookups.
            'rows'         => $this->enrichRows(
                array_slice($rows, ($page - 1) * $perPage, $perPage),
                $o,
            ),
            'total'        => $total,
            'counts'       => $counts,
            'current_page' => $page,
            'last_page'    => max(1, $lastPage),
            'per_page'     => $perPage,
            // Signale au front que la pagination est bornée (et pourquoi) sans le laisser deviner.
            'depth_capped' => $total > self::MERGE_MAX_ROWS,
        ];
    }

    /**
     * Fusion de listes DÉJÀ TRIÉES (k-way merge) : à chaque tour on prend la meilleure tête de
     * liste, puis on avance dans cette liste. Chaque couche est donc consommée exactement dans
     * l'ordre rendu par son repository.
     *
     * ⚠️ Un `usort` global ne marcherait PAS : un retri PHP ne reproduit pas l'ORDER BY de MySQL
     *    (collation `utf8mb4`, gardes de valeurs manquantes propres à chaque repository) et les
     *    ex-aequo se classaient différemment selon le nombre de lignes chargées — 49 lignes en
     *    double sur 8 pages. Ici, ajouter des lignes en fin ne change aucune décision antérieure.
     *
     * La comparaison ENTRE couches n'a pas besoin d'être exacte, seulement déterministe : elle
     * décide de l'entrelacement, jamais de l'ordre interne.
     *
     * @param  array<string, array<int, array>>  $lists  lignes par couche, dans l'ordre du repository
     */
    private function mergeSorted(array $lists, string $sortKey, string $sortDir): array
    {
        $cursors = array_fill_keys(array_keys($lists), 0);
        $out     = [];
        $count   = array_sum(array_map('count', $lists));

        for ($n = 0; $n < $count; $n++) {
            $bestLayer = null;

            foreach ($lists as $layer => $rows) {
                if ($cursors[$layer] >= count($rows)) {
                    continue;
                }
                if ($bestLayer === null
                    || $this->comesFirst($rows[$cursors[$layer]], $lists[$bestLayer][$cursors[$bestLayer]], $sortKey, $sortDir)) {
                    $bestLayer = $layer;
                }
            }

            if ($bestLayer === null) {
                break;
            }

            $out[] = $lists[$bestLayer][$cursors[$bestLayer]++];
        }

        return $out;
    }

    /** `$a` doit-il précéder `$b` ? Comparaison entre têtes de listes de couches différentes. */
    private function comesFirst(array $a, array $b, string $sortKey, string $sortDir): bool
    {
        [$missingA, $va] = $this->sortValue($a, $sortKey);
        [$missingB, $vb] = $this->sortValue($b, $sortKey);

        // Le bucket « valeur manquante » n'est jamais inversé : c'est ce que fait la garde SQL,
        // placée en tête d'ORDER BY et toujours ascendante.
        if ($missingA !== $missingB) {
            return $missingA < $missingB;
        }

        if ($missingA === 1) {
            // Deux valeurs manquantes : départage stable par l'ordre d'affichage des couches.
            return array_search($a['layer'], self::LAYERS, true) < array_search($b['layer'], self::LAYERS, true);
        }

        $cmp = is_string($va) || is_string($vb)
            ? strcasecmp((string) $va, (string) $vb)
            : $va <=> $vb;

        if ($cmp === 0) {
            return array_search($a['layer'], self::LAYERS, true) < array_search($b['layer'], self::LAYERS, true);
        }

        return $sortDir === 'asc' ? $cmp < 0 : $cmp > 0;
    }

    /**
     * Valeur de tri d'une ligne, ramenée à `[manquante, valeur]` — `manquante` vaut 1 pour toute
     * valeur que les repositories poussent en fin de liste.
     *
     * ⚠️ INVARIANT dont dépend toute la fusion : les TROIS repositories poussent les valeurs
     * manquantes EN FIN dans les deux sens (garde `(col IS NULL …) asc` en tête d'ORDER BY).
     * Valeur absente, chaîne vide, non diffusible (`[ND]`) et effectif `0` sont traités pareil —
     * ce que cette fonction reproduit en PHP.
     *
     * Une branche de tri qui repasserait à `COALESCE(col, -1)` (manquant en TÊTE du tri croissant)
     * désynchroniserait la fusion et ferait réapparaître des doublons entre pages.
     */
    private function sortValue(array $r, string $sortKey): array
    {
        $v = match ($sortKey) {
            // Une annonce affiche un prix demandé là où une entreprise affiche une valorisation :
            // c'est la même colonne à l'écran, donc le même critère de tri.
            'value' => $r['price'] ?? $r['valuation'] ?? null,
            default => $r[$sortKey] ?? null,
        };

        // Vide et non diffusible valent absence — comme dans les gardes SQL des repositories.
        if (is_string($v) && (trim($v) === '' || str_starts_with(trim($v), '['))) {
            $v = null;
        }

        return $v !== null ? [0, $v] : [1, null];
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

    private function opportunitesTable(array $o): array
    {
        ['page' => $page, 'perPage' => $perPage, 'sortKey' => $sortKey, 'sortDir' => $sortDir] = $o;

        // `paginate()` résout la page courante depuis la requête HTTP, pas depuis nos paramètres.
        // ⚠️ Indispensable à la fusion multi-couches : elle demande à chaque couche ses `page × 15`
        //    PREMIÈRES lignes (donc toujours la page 1 d'une pagination élargie) alors que l'URL
        //    porte la page réellement consultée. Sans ce resolver, la couche Reprises renvoyait à la
        //    page 4 les lignes 180 à 240 au lieu des 60 premières — des lignes qui n'avaient rien à
        //    faire dans la fusion. En vue mono-couche, `$page` vaut la page de l'URL : aucun effet.
        \Illuminate\Pagination\Paginator::currentPageResolver(fn () => $page);

        // include_unscored : la couche « Reprises » de la carte est EXHAUSTIVE (toutes les is_target,
        // scorées ou non) → cohérent avec les cercles (AnalyticsRepository::getCarteOpportunites).
        $paginator = $this->companyRepository->getPaginatedOpportunities([
            'famille'             => $o['familles'] ?: null,
            'departments'         => $o['departements'] ?: null,
            'search'              => $o['search'] !== '' ? $o['search'] : null,
            'effectifs_min'       => $o['effMin'],
            'effectifs_max'       => $o['effMax'],
            'age_min'             => $o['ageMin'],
            'age_max'             => $o['ageMax'],
            'naf_search'          => $o['nafs'] ?: null,
            'include_unscored'    => true,
            'since_days'          => $o['sinceDays'],
            'plan_cession_sirens' => $this->vendeurRepository->getPlanCessionSirens(),
        ], $sortKey ?? 'score', $sortDir, $perPage);

        // valuation / opportunityScore déjà eager-loaded par buildOpportunityQuery (with([...])) —
        // les autres champs sont des colonnes de `companies` (SELECT companies.*) : aucune requête
        // supplémentaire (pas de N+1). `famille` est dérivée du code NAF en PHP (NafService).
        $rows = collect($paginator->items())->map(fn ($c) => [
            'siren'         => $c->siren,
            'name'          => $c->name,
            'location'      => $c->city,
            'postal_code'   => $c->postal_code,
            'dept'          => $c->postal_code ? $this->extractDept((string) $c->postal_code) : null,
            'score'         => $c->opportunityScore?->score,
            'level'         => $c->opportunityScore?->level,
            'url'           => "/entreprise/{$c->siren}",
            'valuation'     => $c->valuation?->valuation_median !== null ? (float) $c->valuation->valuation_median : null,
            'effectifs'     => $this->plausibleEffectifs($c->effectifs),
            'health_status' => $c->health_status,
            'has_plan_cession' => (bool) ($c->has_plan_cession ?? false),
            'naf_code'      => $c->naf_code,
            'sector'        => $c->naf_code ? $this->nafService->familleSlug((string) $c->naf_code) : null,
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

        return $this->wrapTable('opportunites', $rows, $paginator->total(), $paginator->currentPage(), $paginator->lastPage(), $perPage);
    }

    private function vendeursTable(array $o): array
    {
        $perPage = $o['perPage'];

        $paginator = $this->vendeurRepository->getVendeursPotentiels([
            'famille'       => $o['familles'] ?: null,
            'departement'   => $o['departements'] ?: null,
            'search'        => $o['search'] !== '' ? $o['search'] : null,
            'naf_search'    => $o['nafs'] ?: null,
            'page'          => $o['page'],
            'since_days'    => $o['sinceDays'],
            'effectifs_min' => $o['effMin'],
            'effectifs_max' => $o['effMax'],
            // `vendeur_potentiels.age_dirigeant` est un entier figé au rebuild nocturne : le filtre
            // s'applique donc directement, sans conversion en fenêtre de dates (contrairement aux
            // reprises, qui lisent la date de naissance brute sur `company_officers`).
            'age_min'       => $o['ageMin'],
            'age_max'       => $o['ageMax'],
            // null → le repo retombe sur son défaut (nb_signaux desc, index composite).
            'sort_by'       => $o['sortKey'],
            'sort_dir'      => $o['sortDir'],
        ], $perPage);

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
            'effectifs' => $this->plausibleEffectifs($r->effectifs),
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

        return $this->wrapTable('vendeurs', $rows, $paginator->total(), $paginator->currentPage(), $paginator->lastPage(), $perPage);
    }

    private function annoncesTable(array $o): array
    {
        $perPage = $o['perPage'];

        // Pas de filtre secteur / NAF / effectifs / âge ici : dès que l'un d'eux est posé, la couche
        // est retirée de la liste en amont (`excludesAnnonces`) plutôt que servie non filtrée.
        $result = $this->vendeurRepository->getListings([
            'departement' => $o['departements'] ?: null,
            'search'      => $o['search'] !== '' ? $o['search'] : null,
            'page'        => $o['page'],
            'since_days'  => $o['sinceDays'],
            // null → le repo retombe sur son défaut (date_publication desc).
            'sort_by'     => $o['sortKey'],
            'sort_dir'    => $o['sortDir'],
        ], $perPage);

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
            'effectifs' => $this->plausibleEffectifs($r->effectifs),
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

        return $this->wrapTable('annonces', $rows, $result['total'], $result['current_page'], $result['last_page'], $perPage);
    }

    /**
     * Marché — le stock SIRENE des sociétés actives (`sirene_entreprises`).
     *
     * Vue toujours MONO-SOURCE (cf. `MARKET_LAYER`) : ni fusion, ni k-way merge, ni plafond de
     * profondeur. Tri et pagination sont servis par `SireneRepository`, dont les index rendent la
     * page à ~15 ms sur 4,3 M de lignes.
     *
     * ⚠️ Aucune colonne dérivée d'une qualification — ni score, ni valorisation, ni `health_status`.
     * SIRENE est un registre d'IDENTITÉ : il décrit le marché, il ne le juge pas. C'est la doctrine
     * du Module « Entreprises actives », et la reprendre ici évite deux lectures contradictoires de
     * la même donnée.
     */
    private function activesTable(array $o): array
    {
        $perPage = $o['perPage'];

        // ⚠️ Tri par défaut à l'EFFECTIF DÉCROISSANT, et non `date_creation desc` comme sur
        // `/entreprises-actives`. La question à laquelle cette vue répond est « qui occupe ce
        // marché » : les plus gros employeurs du périmètre filtré y répondent directement.
        //
        // Les deux autres candidats ont été mesurés et écartés — tous deux ouvrent sur des dizaines
        // de pages illisibles, chacun pour une raison propre au stock INSEE :
        //   – `date_creation desc` : **617 dates de création dans le FUTUR** (immatriculations à
        //     date d'effet différée, max mesuré 24/07/2027) → ~40 pages d'entreprises qui n'existent
        //     pas encore ;
        //   – `raison_sociale asc` : **972 raisons sociales commencent par une ponctuation**
        //     (« - = 3D SIS = - », « - 82C »…) → ~65 pages avant d'atteindre « A ».
        //
        // Aucune ligne n'est masquée : les deux tris restent disponibles d'un clic sur l'en-tête.
        // `effectif_approx DESC` n'a besoin d'AUCUNE garde « valeurs manquantes en fin » — en
        // décroissant, les 73 % de lignes à 0 (non renseigné) se rangent d'elles-mêmes en queue —
        // donc l'index reste utilisable (`Backward index scan`, mesuré 20 ms).
        // Cf. `PATTERNS.md` §6 Techniques 6 à 8.
        $sortKey = $o['sortKey'] ?? 'effectif_approx';
        $sortDir = $o['sortKey'] === null ? 'desc' : $o['sortDir'];

        $paginator = $this->sireneRepository->getEntreprisesActives(
            $this->activesFilters($o) + [
                'sort_by'  => $sortKey,
                'sort_dir' => $sortDir,
            ],
            $perPage,
            $o['page'],
        );

        // Toutes les valeurs viennent de la ligne déjà lue par le repository : aucune requête en plus.
        $rows = collect($paginator->items())->map(fn (array $r) => [
            'siren'    => $r['siren'],
            'name'     => $r['raison_sociale'],
            'location' => $r['ville'],
            'postal_code' => $r['code_postal'],
            'dept'     => $this->canonicalDept($r['departement']),
            'url'      => "/entreprises-actives/{$r['siren']}",
            'sector'   => $r['famille'],
            'naf_code' => $r['code_naf'],
            'effectifs' => $this->plausibleEffectifs($r['effectif_approx']),
            // Libellé de la TRANCHE INSEE (« 20 à 49 salariés »). L'effectif n'est jamais un
            // décompte : le code « 12 » ne vaut pas 12 salariés (cf. App\Support\TrancheEffectif).
            'effectif_label' => $r['effectif_label'],
            'legal_form'     => $r['forme_juridique'],
            'categorie'      => $r['categorie_entreprise'],
            // Seule date disponible : la CRÉATION de l'entreprise — pas un événement, contrairement
            // aux trois autres couches. Le front l'étiquette « créée ».
            'date'           => $r['date_creation'],
        ])->all();

        return $this->wrapTable(
            self::MARKET_LAYER,
            $rows,
            $paginator->total(),
            $paginator->currentPage(),
            $paginator->lastPage(),
            $perPage,
        );
    }

    /**
     * Filtres de la page traduits dans le vocabulaire de `SireneRepository`.
     *
     * Partagé par la liste (`activesTable`) et par le comptage (`layerCount`) — ce dernier s'en sert
     * aussi comme **clé de cache**, d'où l'absence de tout ce qui relève du tri ou de la pagination.
     *
     * ⚠️ Le filtre « Fraîcheur » tombe sur `creee_apres`, donc sur la date de CRÉATION : « 30 jours »
     * signifie ici « immatriculée dans les 30 derniers jours », là où il veut dire « procédure /
     * signal / publication récente » sur les autres couches. Sémantique différente, assumée et
     * étiquetée côté front — c'est la seule date que le stock porte.
     *
     * ⚠️ Ni `age_min`/`age_max` : le stock n'a pas de dirigeant du tout, un filtre d'âge retire la
     * source (`excludesActives`) au lieu de la laisser passer non filtrée.
     */
    private function activesFilters(array $o): array
    {
        return [
            'famille'      => $o['familles'] ?: null,
            'departement'  => $o['departements'] ?: null,
            'naf'          => $o['nafs'] ?: null,
            'search'       => $o['search'] !== '' ? $o['search'] : null,
            'effectif_min' => $o['effMin'],
            'effectif_max' => $o['effMax'],
            'creee_apres'  => \App\Support\Freshness::cutoffFor($o['sinceDays']),
        ];
    }

    /**
     * Code département canonique à partir du code INSEE de `sirene_entreprises`.
     *
     * ⚠️ L'INSEE écrit la Corse `2A`/`2B` ; la carte, `departmentCoordinates` et les trois autres
     * couches ne connaissent que `20`. Sans cette conversion, une ligne corse n'a pas de centroïde
     * côté front et le clic « localiser » ne mène nulle part. Réciproque de l'expansion faite par
     * `SireneRepository::expandDepartements()` sur le filtre.
     */
    private function canonicalDept(?string $code): ?string
    {
        $code = strtoupper(trim((string) $code));

        if ($code === '') {
            return null;
        }

        return in_array($code, ['2A', '2B'], true) ? '20' : $code;
    }

    /**
     * Catégories hors périmètre des filtres courants.
     *
     * ⚠️ SOURCE UNIQUE de la règle : elle sert à les retirer de `tabs` (`buildTableData`) ET à
     * mettre leur compteur à 0 (`layerCounts`). Ces deux endroits ont déjà porté chacun leur copie
     * de la condition, et elles ont divergé — la case « Annonces » annonçait 488 résultats sur une
     * catégorie retirée de la liste. Ne pas réintroduire de test local.
     *
     * @return array<int, string>
     */
    private function excludedLayers(array $filters): array
    {
        $excluded = [];

        if ($this->excludesAnnonces($filters)) {
            $excluded[] = 'annonces';
        }

        if ($this->excludesActives($filters)) {
            $excluded[] = self::MARKET_LAYER;
        }

        return $excluded;
    }

    /**
     * La source Marché est-elle hors périmètre des filtres courants ?
     *
     * Un filtre d'âge du dirigeant l'exclut : `sirene_entreprises` ne contient **aucun dirigeant**
     * (0 % de couverture, contre 89 % des reprises et 72 % des vendeurs) — SIRENE est un registre
     * d'identité, pas de personnes. Même parti pris que pour les annonces : on ne mélange pas des
     * lignes conformes au filtre avec des lignes dont on ignore si elles le sont.
     *
     * Les autres filtres, eux, s'appliquent tous : secteur et code NAF à 100 %, département à
     * 78,1 %, effectif à 26,7 %, recherche texte à 100 %.
     */
    private function excludesActives(array $filters): bool
    {
        return ($filters['ageMin'] ?? null) !== null
            || ($filters['ageMax'] ?? null) !== null;
    }

    /**
     * La couche Annonces est-elle hors périmètre des filtres courants ?
     *
     * Un filtre secteur, code NAF, effectifs ou âge du dirigeant l'EXCLUT plutôt que de la laisser
     * passer non filtrée : `listings` n'a pas de code d'activité (57 annonces sur 501 en ont un
     * atteignable), son effectif n'est connu que sur 4,2 % des lignes et l'âge du dirigeant sur
     * 0,6 %. Les garder mélangerait lignes conformes et non conformes dans le même tableau.
     *
     * ⚠️ SOURCE UNIQUE de la règle : elle sert à retirer la couche de `tabs` (`buildTableData`) ET
     *    à mettre son compteur à 0 (`layerCounts`). Recopiée aux deux endroits, elle a divergé et
     *    la case « Annonces » annonçait 488 résultats sur une catégorie retirée de la liste.
     */
    private function excludesAnnonces(array $filters): bool
    {
        return ! empty($filters['familles'])
            || ! empty($filters['nafs'])
            || ($filters['effMin'] ?? null) !== null
            || ($filters['effMax'] ?? null) !== null
            || ($filters['ageMin'] ?? null) !== null
            || ($filters['ageMax'] ?? null) !== null;
    }

    /**
     * Entier strictement positif, ou null. Utilisé pour les bornes d'effectifs : une borne à 0 n'a
     * pas de sens ici (`effectifs = 0` signifie « non renseigné », cf. MAX_PLAUSIBLE_EFFECTIFS) et
     * une valeur non numérique doit valoir « pas de borne », pas « borne à 0 » — qui ne renverrait
     * plus rien.
     */
    private function positiveIntOrNull($value): ?int
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        $n = (int) $value;

        return $n > 0 ? min($n, self::MAX_PLAUSIBLE_EFFECTIFS) : null;
    }

    /**
     * Borne d'âge de dirigeant exploitable, ou null (= pas de borne).
     *
     * Même parti pris que `positiveIntOrNull()` : une valeur non numérique vaut « pas de borne »,
     * jamais « borne à 0 » — qui ne renverrait plus rien. Les valeurs hors plausibilité sont
     * ramenées dans l'intervalle plutôt que rejetées : un `age_max=200` bricolé dans l'URL doit
     * donner la même liste qu'une absence de borne haute, pas une liste vide.
     */
    private function ageBoundOrNull($value): ?int
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        return max(
            \App\Support\AgeDirigeant::MIN_PLAUSIBLE,
            min((int) $value, \App\Support\AgeDirigeant::MAX_PLAUSIBLE),
        );
    }

    private function wrapTable(string $tab, array $rows, int $total, int $currentPage, int $lastPage, int $perPage): array
    {
        return [
            'tab'          => $tab,
            'rows'         => $rows,
            'total'        => $total,
            'current_page' => $currentPage,
            'last_page'    => $lastPage,
            // Taille de page RÉELLEMENT servie, pas la constante : le sélecteur du tableau la fait
            // varier (15/50/100), et la fusion demande à chaque couche `page × perPage` lignes.
            'per_page'     => $perPage,
        ];
    }

    /**
     * Coordonnées + CA + dirigeant — attachés UNIQUEMENT aux lignes réellement affichées, jamais aux
     * lignes candidates d'une fusion. En vue fusionnée, chaque couche remonte `page × 15` lignes dont
     * une poignée survit au tri global : enrichir avant le découpage ferait, à la page 200, 9 000
     * lookups pour 15 lignes à l'écran.
     *
     * Trois requêtes par page au total, quelle que soit la couche et quel que soit le nombre de
     * lignes affichées.
     */
    private function enrichRows(array $rows, array $filters = []): array
    {
        return $this->attachDirigeants(
            $this->attachFinancials($this->attachCoords($rows)),
            $filters,
        );
    }

    /**
     * Attache le dirigeant et son âge (`dirigeant`, `dirigeant_role`, `age`) à chaque ligne via son
     * SIREN — une seule requête pour la page.
     *
     * Source : `company_officers` (import INPI RNE), couverture 89 % des reprises.
     *
     * ⚠️ N'écrase JAMAIS une valeur déjà posée par la couche. Les vendeurs portent l'âge figé au
     *    rebuild nocturne ; le recalculer ferait diverger la valeur affichée de celle sur laquelle
     *    le filtre et le score ont porté.
     *
     * ⚠️ Quand une entreprise a plusieurs dirigeants (1,4 % des reprises) : celui qui tombe dans
     *    la tranche filtrée s'il existe, sinon le plus âgé. Sans cette règle, une ligne retenue par
     *    le filtre (`EXISTS` : au moins un dirigeant dans la tranche) pouvait afficher l'âge d'un
     *    AUTRE dirigeant, hors tranche — une ligne qui contredit son propre filtre.
     */
    private function attachDirigeants(array $rows, array $filters = []): array
    {
        $sirens = array_values(array_filter(array_map(
            fn ($r) => self::layerKnowsAge($r) ? null : ($r['siren'] ?? null),
            $rows,
        )));

        $officers = empty($sirens)
            ? collect()
            : $this->companyRepository->getActiveOfficersBySirens($sirens);

        $ageMin = $filters['ageMin'] ?? null;
        $ageMax = $filters['ageMax'] ?? null;

        return array_map(function ($r) use ($officers, $ageMin, $ageMax) {
            $known = self::layerKnowsAge($r);

            // Poser les clés même quand il n'y a rien à attacher : une ligne dont la clé `age`
            // manque et une ligne dont l'âge est inconnu doivent se lire pareil côté front (les
            // annonces sans SIREN tombaient dans le premier cas).
            $r += ['dirigeant' => null, 'dirigeant_role' => null, 'age' => null];

            if ($known || empty($r['siren'])) {
                return $r;
            }

            $candidats = ($officers->get($r['siren']) ?? collect())
                ->map(fn ($o) => [
                    'name' => $o->name,
                    'role' => $o->role,
                    'age'  => AgeDirigeant::fromBirthDate($o->birth_date),
                ])
                // Le plus âgé d'abord : à défaut de correspondance avec le filtre, c'est lui qui
                // porte l'enjeu de transmission. Les dates implausibles (`age` null) passent en
                // fin plutôt qu'à la trappe : leur porteur a un NOM, et le perdre avec son âge
                // ferait afficher « — » sur des lignes dont on connaît le dirigeant (10 reprises).
                ->sortByDesc(fn ($o) => $o['age'] ?? -1)
                ->values();

            // `age` null explicitement écarté : sans ce test, la comparaison s'appuierait sur la
            // conversion `null` → 0 de PHP pour ne pas matcher — un comportement juste par accident.
            $retenu = $candidats->first(fn ($o) => $o['age'] !== null
                    && ($ageMin === null || $o['age'] >= $ageMin)
                    && ($ageMax === null || $o['age'] <= $ageMax))
                ?? $candidats->first();

            $r['dirigeant']      = $retenu['name'] ?? null;
            $r['dirigeant_role'] = RoleDirigeant::label($retenu['role'] ?? null);
            $r['age']            = $retenu['age'] ?? null;

            return $r;
        }, $rows);
    }

    /**
     * La couche a-t-elle DÉJÀ répondu sur l'âge du dirigeant de cette ligne ?
     *
     * ⚠️ Contrat : une couche qui connaît l'âge pose la clé `age`, MÊME À `null`. Seuls les
     *    vendeurs la posent ; reprises et annonces sont remplies par `attachDirigeants()`.
     *
     * ⚠️ Le test porte sur la PRÉSENCE de la clé, jamais sur sa valeur : `($r['age'] ?? null) === null`
     *    ne distingue pas « clé absente » de « clé à null » et écrasait l'âge des 814 vendeurs dont
     *    `age_dirigeant` est NULL avec une valeur d'une AUTRE source que celle du score et du filtre
     *    (badge « zone de cession » sur une ligne dont le critère d'âge vaut 0/30).
     */
    private static function layerKnowsAge(array $row): bool
    {
        return array_key_exists('age', $row);
    }

    /**
     * Attache le CA du dernier exercice connu (`revenue` + `fiscal_year`) à chaque ligne via son
     * SIREN — une seule requête pour la page, quelle que soit la couche.
     *
     * Source : `financial_data` (INPI + DataInfogreffe), couverture 30,6 % des reprises et
     * marginale ailleurs — affiché « — » plutôt que masqué, l'absence de comptes déposés étant
     * elle-même une information.
     *
     * ⚠️ Attaché APRÈS la pagination : la colonne « CA » n'est donc pas triable (volontairement
     *    absente de `SORTABLE`).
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
     * Effectif affichable, ou null si la valeur est absente ou aberrante (cf.
     * `MAX_PLAUSIBLE_EFFECTIFS`). Le front rend « — » dans les deux cas : une donnée manifestement
     * fausse n'apprend rien, contrairement à l'aveu qu'on ne la connaît pas.
     *
     * ⚠️ `0` est conservé tel quel : le front le traite déjà comme « non renseigné » et le tri SQL
     *    le pousse en fin au même titre que NULL — le transformer ici masquerait cette convention.
     */
    private function plausibleEffectifs(mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }

        $effectifs = (int) $value;

        return $effectifs > self::MAX_PLAUSIBLE_EFFECTIFS ? null : $effectifs;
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
