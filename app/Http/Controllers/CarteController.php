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

    /** Les 3 couches, dans l'ordre d'affichage. Source de vérité du paramètre `tabs[]`. */
    private const LAYERS = ['opportunites', 'vendeurs', 'annonces'];

    /**
     * Profondeur maximale de pagination en vue fusionnée (cf. `mergedRows`) : à la page P, chaque
     * couche remonte P × 15 lignes, le coût croît donc linéairement. 200 pages = 3 000 lignes par
     * couche, largement au-delà d'un usage réel — au-delà, on demande d'affiner les filtres.
     */
    private const MERGE_MAX_DEPTH = 200;

    /** Tri par défaut de la vue fusionnée : la date est le seul critère renseigné à 100 % partout. */
    private const MERGED_DEFAULT_SORT = 'date';

    /**
     * Où chaque repository place les valeurs MANQUANTES, par critère et par couche. Le tri PHP de la
     * fusion doit reproduire cette règle à l'identique : sinon l'ordre d'une couche dans la liste
     * fusionnée diffère de celui dans lequel elle a été chargée, et les lignes remontées à la page N
     * ne sont plus les bonnes candidates — d'où des doublons entre pages (mesuré : 49 sur `name` asc).
     *
     *  – 'end'    : garde `(col IS NULL …) asc` en tête d'ORDER BY → manquants en fin DANS LES DEUX SENS
     *  – 'lowest' : `COALESCE(col, -1)`, ou absence de garde côté MySQL → manquant = plus petite valeur,
     *               donc en tête sur `asc` et en fin sur `desc`
     *
     * Les critères texte (`name`, `location`, `sector`) valent 'end' partout : valeur absente, chaîne
     * vide et non diffusible (`[ND]`) y sont traitées de la même façon par les trois repositories.
     */
    private const MERGED_MISSING = [
        'score' => ['opportunites' => 'end', 'vendeurs' => 'lowest', 'annonces' => 'lowest'],
        'value' => ['opportunites' => 'lowest', 'vendeurs' => 'end', 'annonces' => 'end'],
    ];

    /**
     * Critères de tri utilisables quand PLUSIEURS couches sont affichées : uniquement ceux qui
     * existent dans les trois, sinon une partie de la liste serait ordonnée au hasard.
     * Chaque entrée traduit le critère commun en clé de tri propre à chaque couche.
     *
     * Absents ici (présents dans `SORTABLE` en vue mono-couche) : `staff` et `signals`, qui n'ont
     * pas d'équivalent sur les annonces.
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
        // Les couches cochées (« Reprises / Vendeurs / Annonces ») filtrent le tableau comme elles
        // filtrent la carte.
        $requested = $this->cleanArray($request->get('tabs', $request->get('tab', [])));
        $tabs      = array_values(array_intersect(self::LAYERS, $requested));
        if (empty($tabs)) {
            // Paramètre absent → les trois, comme au chargement de la page. Paramètre présent mais
            // sans couche valide → aucune (le front envoie une sentinelle quand tout est décoché) :
            // la liste est vide, mais les compteurs des chips restent calculés pour que l'utilisateur
            // voie ce que chaque case lui rendrait.
            $tabs = empty($requested) ? self::LAYERS : [];
        }

        $familles     = $this->cleanArray($request->get('familles', []));
        $departements = $this->cleanArray($request->get('departements', []));
        $nafs         = $this->cleanArray($request->get('naf', []));
        $search       = (string) $request->get('q', '');
        $page         = max(1, (int) $request->get('page', 1));
        // Filtre de fraîcheur (segmented control carte) — 7/30/90/365 jours, null = « Tout ».
        $sinceDays    = \App\Support\Freshness::daysFor($request->get('since_days'));

        $sortCol = (string) $request->get('sort', '');
        $asc     = $request->get('dir') === 'asc';

        $filters = compact('familles', 'departements', 'nafs', 'search', 'sinceDays');

        // Aucune case cochée : rien à lister, mais les compteurs restent calculés (voir plus bas).
        if (empty($tabs)) {
            $data = ['tab' => null, 'rows' => [], 'total' => 0, 'current_page' => 1, 'last_page' => 1, 'sort' => null, 'dir' => 'desc'];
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

            $data         = $this->layerRows($tab, $filters
                + ['page' => $page, 'perPage' => self::TABLE_PER_PAGE, 'sortKey' => $sortKey, 'sortDir' => $sortDir]);
            $data['rows'] = $this->enrichRows($data['rows']);
            $data['sort'] = $sortKey !== null ? $sortCol : null;
            $data['dir']  = $sortDir;
        } else {
            $sortKey = isset(self::MERGED_SORTABLE[$sortCol]) ? $sortCol : self::MERGED_DEFAULT_SORT;
            $sortDir = isset(self::MERGED_SORTABLE[$sortCol]) && $asc ? 'asc' : 'desc';

            $data         = $this->mergedRows($tabs, $filters
                + ['page' => $page, 'sortKey' => $sortKey, 'sortDir' => $sortDir]);
            $data['sort'] = $sortKey;
            $data['dir']  = $sortDir;
        }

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

        $counts = [];
        foreach (self::LAYERS as $layer) {
            $counts[$layer] = $known[$layer] ?? $this->layerCount($layer, $filters);
        }

        return $counts;
    }

    /** Total d'une catégorie pour les filtres courants, sans pagination ni tri. */
    private function layerCount(string $layer, array $filters): int
    {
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
     */
    private function layerRows(string $tab, array $o): array
    {
        return match ($tab) {
            'vendeurs' => $this->vendeursTable($o['familles'], $o['departements'], $o['search'], $o['page'], $o['sinceDays'], $o['sortKey'], $o['sortDir'], $o['perPage']),
            'annonces' => $this->annoncesTable($o['departements'], $o['search'], $o['page'], $o['sinceDays'], $o['sortKey'], $o['sortDir'], $o['perPage']),
            default    => $this->opportunitesTable($o['familles'], $o['departements'], $o['search'], $o['nafs'], $o['page'], $o['sinceDays'], $o['sortKey'], $o['sortDir'], $o['perPage']),
        };
    }

    /**
     * Liste fusionnée des couches cochées — une seule liste triée et paginée, toutes catégories
     * mélangées (chaque ligne porte son `layer`).
     *
     * Pagination par fusion PHP, même stratégie que `ModuleCessions\EntreprisesController` : plutôt
     * qu'un `UNION` SQL sur des sources hétérogènes (3 tables, 3 jeux de colonnes, 3 index), on
     * demande à chaque couche ses `offset + perPage` premières lignes **déjà triées par son index**,
     * puis on fusionne, retrie et découpe en mémoire. Le total est la somme des totaux par couche.
     *
     * ⚠️ Coût croissant avec la profondeur : à la page P, chaque couche remonte P × 15 lignes. D'où
     *    `MERGE_MAX_DEPTH` — au-delà, la pagination s'arrête et l'utilisateur doit affiner ses
     *    filtres (le tableau existe pour constituer une liste, pas pour feuilleter 188 000 lignes).
     */
    private function mergedRows(array $tabs, array $o): array
    {
        $page = min($o['page'], self::MERGE_MAX_DEPTH);
        $need = $page * self::TABLE_PER_PAGE;

        $lists  = [];
        $counts = [];
        $total  = 0;

        foreach ($tabs as $tab) {
            // Chaque couche trie sur SA colonne correspondant au critère commun (ex. `date` →
            // procedure_date / dernier_signal / date_publication) : les `$need` lignes remontées
            // sont donc bien les meilleures candidates de cette couche pour le tri demandé.
            // array_merge (et non `+`) : l'union de tableaux garde la valeur de gauche en cas de
            // collision, donc `$o + [...]` conserverait le critère COMMUN comme clé de tri de la
            // couche — et le repository recevrait une colonne qui n'existe pas dans sa table.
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
        $lastPage = min((int) ceil(max($total, 1) / self::TABLE_PER_PAGE), self::MERGE_MAX_DEPTH);

        return [
            // Enrichissement APRÈS le découpage : seules les 15 lignes affichées coûtent des lookups.
            'rows'         => $this->enrichRows(
                array_slice($rows, ($page - 1) * self::TABLE_PER_PAGE, self::TABLE_PER_PAGE),
            ),
            'total'        => $total,
            'counts'       => $counts,
            'current_page' => $page,
            'last_page'    => max(1, $lastPage),
            // Signale au front que la pagination est bornée (et pourquoi) sans le laisser deviner.
            'depth_capped' => $total > self::MERGE_MAX_DEPTH * self::TABLE_PER_PAGE,
        ];
    }

    /**
     * Fusion de listes DÉJÀ TRIÉES (k-way merge) : à chaque tour on prend la meilleure tête de
     * liste, puis on avance dans cette liste. Chaque couche est donc consommée exactement dans
     * l'ordre rendu par son repository.
     *
     * ⚠️ C'est ce qui rend la pagination stable, et un `usort` global ne le permettrait pas : un
     *    retri par valeur en PHP ne reproduit PAS l'ORDER BY de MySQL (collation `utf8mb4` sur les
     *    accents et la ponctuation, gardes de valeurs manquantes propres à chaque repository). Les
     *    ex-aequo se retrouvaient alors classés différemment selon le nombre de lignes chargées,
     *    donc différemment d'une page à l'autre — mesuré : 49 lignes en double sur 8 pages, tri par
     *    nom croissant. Ici, ajouter des lignes en fin de liste ne peut pas changer les décisions
     *    déjà prises : la ligne en position P reste en position P à toutes les profondeurs.
     *
     * La comparaison ENTRE couches, elle, n'a pas besoin d'être exacte au caractère près — il suffit
     * qu'elle soit déterministe : elle décide de l'entrelacement, jamais de l'ordre interne.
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
     * Valeur de tri d'une ligne, ramenée à `[manquante, valeur]` selon la convention de SA couche
     * (cf. `MERGED_MISSING`) — une valeur absente ne se place pas au même endroit d'un repository
     * à l'autre.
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

        if ($v !== null) {
            return [0, $v];
        }

        return (self::MERGED_MISSING[$sortKey][$r['layer'] ?? ''] ?? 'end') === 'lowest'
            ? [0, -1]    // manquante = plus petite valeur : suit le sens du tri
            : [1, null]; // manquante = toujours en fin, quel que soit le sens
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

    private function opportunitesTable(array $familles, array $departements, string $search, array $nafs, int $page, ?int $sinceDays = null, ?string $sortKey = null, string $sortDir = 'desc', int $perPage = self::TABLE_PER_PAGE): array
    {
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
            'famille'             => $familles ?: null,
            'departments'         => $departements ?: null,
            'search'              => $search !== '' ? $search : null,
            'naf_search'          => $nafs ?: null,
            'include_unscored'    => true,
            'since_days'          => $sinceDays,
            'plan_cession_sirens' => $this->vendeurRepository->getPlanCessionSirens(),
        ], $sortKey ?? 'score', $sortDir, $perPage);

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

    private function vendeursTable(array $familles, array $departements, string $search, int $page, ?int $sinceDays = null, ?string $sortKey = null, string $sortDir = 'desc', int $perPage = self::TABLE_PER_PAGE): array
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

    private function annoncesTable(array $departements, string $search, int $page, ?int $sinceDays = null, ?string $sortKey = null, string $sortDir = 'desc', int $perPage = self::TABLE_PER_PAGE): array
    {
        $result = $this->vendeurRepository->getListings([
            'departement' => $departements ?: null,
            'search'      => $search !== '' ? $search : null,
            'page'        => $page,
            'since_days'  => $sinceDays,
            // null → le repo retombe sur son défaut (date_publication desc).
            'sort_by'     => $sortKey,
            'sort_dir'    => $sortDir,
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
            'rows'         => $rows,
            'total'        => $total,
            'current_page' => $currentPage,
            'last_page'    => $lastPage,
        ];
    }

    /**
     * Coordonnées + CA — attachés UNIQUEMENT aux lignes réellement affichées, jamais aux lignes
     * candidates d'une fusion. En vue fusionnée, chaque couche remonte `page × 15` lignes dont une
     * poignée survit au tri global : enrichir avant le découpage ferait, à la page 200, 9 000
     * lookups pour 15 lignes à l'écran.
     */
    private function enrichRows(array $rows): array
    {
        return $this->attachFinancials($this->attachCoords($rows));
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
