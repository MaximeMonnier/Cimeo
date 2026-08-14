<?php

namespace App\Http\Controllers;

use App\Repository\AnalyticsRepository;
use App\Repository\CompanyRepository;
use App\Repository\VendeurRepository;
use App\Services\NafService;
use App\Support\AgeDirigeant;
use App\Support\RoleDirigeant;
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
     * Tailles de page proposées par le sélecteur du tableau. Whitelist stricte — la valeur finit
     * dans un `LIMIT` et dimensionne le travail de la fusion. Toute autre valeur retombe sur 15.
     */
    private const TABLE_PER_PAGE_OPTIONS = [15, 50, 100];

    /** Les 3 couches, dans l'ordre d'affichage. Source de vérité du paramètre `tabs[]`. */
    private const LAYERS = ['opportunites', 'vendeurs', 'annonces'];

    /**
     * Plafond de plausibilité d'un effectif. L'effectif n'est jamais un décompte réel : il est
     * dérivé de la TRANCHE INSEE (`AnnuaireEntreprisesService::mapEffectifTranche()`), dont la
     * valeur la plus haute est 10 000 (tranche « 53 » = 10 000 salariés et plus). Toute valeur
     * au-dessus est donc corrompue, pas un grand groupe.
     *
     * Mesuré en base (août 2026) : 24 reprises portaient `250 001` — une boulangerie, un éco-lodge,
     * un cabinet de conseil (l'une d'elles déclare 2 salariés dans ses comptes). Elles occupaient la
     * première page dès qu'on triait par effectif décroissant. Les lignes ont été remises à `0`
     * (`companies.effectifs` est `NOT NULL DEFAULT 0` — sur cette colonne, `0` EST la valeur
     * « non renseigné », d'où la garde `IS NULL OR = 0` des tris) ; cette borne empêche une nouvelle
     * valeur aberrante de ressortir dans le tableau. ⚠️ À rejouer en prod :
     * `UPDATE companies SET effectifs = 0 WHERE effectifs > 10000`.
     */
    private const MAX_PLAUSIBLE_EFFECTIFS = 10000;

    /**
     * Profondeur maximale de la vue fusionnée, exprimée en LIGNES remontées par couche (cf.
     * `mergedRows`) : à la page P, chaque couche remonte `P × perPage` lignes, le coût croît donc
     * linéairement avec la profondeur ET avec la taille de page.
     *
     * ⚠️ Exprimé en lignes, pas en pages : un plafond en pages voudrait dire trois budgets de
     * travail différents selon le sélecteur (à 100/page, 200 pages = 20 000 lignes par couche, soit
     * plusieurs secondes). En lignes, le budget est constant — 200 pages à 15, 60 à 50, 30 à 100.
     */
    private const MERGE_MAX_ROWS = 3000;

    /** Tri par défaut de la vue fusionnée : la date est le seul critère renseigné à 100 % partout. */
    private const MERGED_DEFAULT_SORT = 'date';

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
     * Volontairement absents (mesurés en base le 14/08/2026, pas des oublis — les volumes bougent à
     * chaque scan, ce sont les ORDRES DE GRANDEUR qui justifient l'absence, pas le chiffre exact) :
     *  – vendeurs / `value`   : `valuation_median` renseignée sur 0,7 % des lignes (1 341/181 542)
     *                           → la colonne n'est même plus affichée sur cette couche.
     *  – annonces / `score`   : `vendeur_score` renseigné sur 3 % (15/501) → idem.
     *  – annonces / `staff`   : effectifs connus sur 22/501 annonces.
     *  – annonces / `sector`  : `secteur_raw` est NULL sur 100 % des annonces JAL (200) et Greffe
     *                           (194) ; seul Transentreprise le renseigne (107), et sur 90 d'entre
     *                           elles la valeur RECOPIE le titre. La colonne a été retirée de cette
     *                           couche côté front — trier dessus n'ordonnerait que du vide et des
     *                           doublons du nom. ⚠️ La clé reste dans `MERGED_SORTABLE` : en vue
     *                           fusionnée, les annonces doivent bien s'ordonner sur *quelque chose*
     *                           quand l'utilisateur trie par secteur, et le payload continue de
     *                           porter la valeur brute — c'est ce qui garde le k-way merge aligné
     *                           sur l'ORDER BY SQL (cf. l'invariant documenté sur `sortValue()`).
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
     *
     * `dirigeant` / `dirigeant_role` / `age` sont complétés pour les lignes qui n'en portent pas
     * (reprises) par `attachDirigeants()` — une requête par page.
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

        $sortCol = (string) $request->get('sort', '');
        $asc     = $request->get('dir') === 'asc';

        $filters = compact('familles', 'departements', 'nafs', 'search', 'sinceDays', 'effMin', 'effMax', 'ageMin', 'ageMax');

        if ($this->excludesAnnonces($filters)) {
            $tabs = array_values(array_diff($tabs, ['annonces']));
        }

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

            $data         = $this->layerRows($tab, $filters
                + ['page' => $page, 'perPage' => $perPage, 'sortKey' => $sortKey, 'sortDir' => $sortDir]);
            $data['rows'] = $this->enrichRows($data['rows'], $filters);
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

        // Annonces hors périmètre : leur compteur vaut 0, pas leur total non filtré — afficher
        // « 488 » sur une case qui ne rendrait aucune ligne conforme au filtre serait exactement le
        // genre d'écart qui décrédibilise le tableau. ⚠️ La règle vient de `excludesAnnonces()` et
        // NON d'une condition recopiée ici : les deux ont divergé (le filtre effectifs manquait de ce
        // côté, la case annonçait donc 488 lignes sur une catégorie déjà retirée de `tabs`).
        $excluded = $this->excludesAnnonces($filters);

        $counts = [];
        foreach (self::LAYERS as $layer) {
            $counts[$layer] = $layer === 'annonces' && $excluded
                ? 0
                : $known[$layer] ?? $this->layerCount($layer, $filters);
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
            'vendeurs' => $this->vendeursTable($o),
            'annonces' => $this->annoncesTable($o),
            default    => $this->opportunitesTable($o),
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
     * ⚠️ Coût croissant avec la profondeur : à la page P, chaque couche remonte `P × perPage` lignes.
     *    D'où `MERGE_MAX_ROWS` — au-delà, la pagination s'arrête et l'utilisateur doit affiner ses
     *    filtres (le tableau existe pour constituer une liste, pas pour feuilleter 188 000 lignes).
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
     * Valeur de tri d'une ligne, ramenée à `[manquante, valeur]` — `manquante` vaut 1 pour toute
     * valeur que les repositories poussent en fin de liste.
     *
     * ⚠️ INVARIANT dont dépend toute la fusion : les TROIS repositories poussent les valeurs
     * manquantes EN FIN, dans les deux sens de tri (garde `(col IS NULL …) asc` en tête d'ORDER BY)
     * — `CompanyRepository::getPaginatedOpportunities`, `VendeurRepository::applyVendeurSort` et
     * `applyListingSort`. Valeur absente, chaîne vide, non diffusible (`[ND]`) et effectif `0` y
     * sont traités de la même façon, ce que cette fonction reproduit en PHP.
     *
     * Si une branche de tri repassait un jour à un `COALESCE(col, -1)` (= manquant en TÊTE du tri
     * croissant), l'ordre d'une couche dans la liste fusionnée cesserait de correspondre à celui
     * dans lequel elle a été chargée : les lignes remontées à la page N ne seraient plus les bonnes
     * candidates, d'où des doublons entre pages (mesuré : 49 sur `name` asc avant correction).
     * Toute nouvelle branche de tri doit donc suivre la convention.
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
            'dept'          => $c->postal_code ? $this->extractDept((string) $c->postal_code) : null,
            'score'         => $c->opportunityScore?->score,
            'level'         => $c->opportunityScore?->level,
            'url'           => "/entreprise/{$c->siren}",
            'valuation'     => $c->valuation?->valuation_median !== null ? (float) $c->valuation->valuation_median : null,
            'effectifs'     => $this->plausibleEffectifs($c->effectifs),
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
     * La couche Annonces est-elle hors périmètre des filtres courants ?
     *
     * Un filtre secteur, code NAF, effectifs ou âge du dirigeant l'EXCLUT au lieu de la laisser
     * passer non filtrée : `listings` ne porte pas de code d'activité (seules 57 annonces sur 501
     * en ont un atteignable, via la `companies` du SIREN résolu), son effectif n'est connu que sur
     * 21 lignes (4,2 %) et l'âge de son dirigeant sur 3 lignes (0,6 %).
     * Les conserver mélangerait dans un même tableau des lignes conformes au filtre et des lignes
     * qui ne le sont pas — l'utilisateur ne pourrait plus se fier à ce qu'il lit. On les retire, et
     * le front le DIT, comme la vue carte le fait déjà en grisant la couche.
     *
     * ⚠️ SOURCE UNIQUE de la règle, volontairement : elle sert à la fois à retirer la couche de
     *    `tabs` (`buildTableData`) et à mettre son compteur à 0 (`layerCounts`). Recopiée aux deux
     *    endroits, elle a divergé — le filtre effectifs manquait côté compteurs, si bien que la case
     *    « Annonces » annonçait 488 résultats sur une catégorie déjà retirée de la liste.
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
     * Comble un trou d'affichage : la date de naissance des dirigeants est en base depuis l'import
     * INPI RNE et couvre **89 % des reprises** (31 404/35 253), mais la couche Reprises ne la lisait
     * pas — seuls les vendeurs affichaient un âge, servi par `vendeur_potentiels`.
     *
     * ⚠️ **N'écrase jamais une valeur déjà posée par la couche.** Les vendeurs portent l'âge figé au
     *    rebuild nocturne ; le recalculer ici depuis `company_officers` ferait diverger la valeur
     *    affichée de celle sur laquelle le filtre et le score ont porté.
     *
     * ⚠️ **Choix du dirigeant quand il y en a plusieurs** (1,4 % des reprises, jusqu'à 7) : celui
     *    qui tombe dans la tranche d'âge filtrée s'il en existe un, sinon le plus âgé. Sans cette
     *    règle, une ligne retenue par le filtre (`EXISTS` : au moins un dirigeant dans la tranche)
     *    pouvait afficher l'âge d'un AUTRE dirigeant, hors tranche — une ligne qui contredit son
     *    propre filtre. L'alternative testée (filtrer sur `MIN(birth_date)`, donc sur le seul
     *    dirigeant affiché) coûtait 937 ms contre 116 ms pour 6 lignes d'écart sur 5 195.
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
     * ⚠️ Contrat : **une couche qui connaît l'âge pose la clé `age`, même à `null`.** C'est le cas
     *    des vendeurs (`vendeursTable` la pose depuis `vendeur_potentiels.age_dirigeant`) ; les
     *    reprises et les annonces ne la posent pas, c'est `attachDirigeants()` qui la remplit.
     *
     * ⚠️ Le test porte sur la PRÉSENCE de la clé, pas sur sa valeur. Une garde `($r['age'] ?? null)
     *    === null` ne distingue pas les deux cas et écrasait l'âge des **814 vendeurs** dont
     *    `age_dirigeant` est NULL — leur ligne affichait alors un âge tiré de `company_officers`,
     *    donc d'une source AUTRE que celle qui a produit leur score et que celle qu'interroge le
     *    filtre : badge « zone de cession » sur une entreprise dont le critère d'âge vaut 0/30, et
     *    disparition de la ligne dès qu'on filtre sur cette même tranche.
     */
    private static function layerKnowsAge(array $row): bool
    {
        return array_key_exists('age', $row);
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
