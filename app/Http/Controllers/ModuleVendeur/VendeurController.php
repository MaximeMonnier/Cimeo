<?php

namespace App\Http\Controllers\ModuleVendeur;

use App\Http\Controllers\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use App\Repository\MaNewsRepository;
use App\Repository\VendeurRepository;
use App\Services\NafService;
use App\Support\CacheKeys;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class VendeurController extends Controller
{
    use ApiResponds;

    public function __construct(
        private VendeurRepository $repository,
        private MaNewsRepository  $maNewsRepository,
        private NafService        $naf,
    ) {}

    /**
     * Page Dashboard Module Vendeur.
     *
     * GET /module-vendeur
     */
    public function page(Request $request): Response
    {
        return Inertia::render('ModuleVendeur/Dashboard', [
            'stats'        => $this->repository->getStats(),
            'top_vendeurs' => $this->repository->getTopVendeurs(10),
        ]);
    }

    /**
     * Page Vendeurs potentiels.
     *
     * GET /module-vendeur/vendeurs
     */
    public function vendeurs(Request $request): Response
    {
        $filters = $this->extractVendeurFilters($request);

        return Inertia::render('ModuleVendeur/Vendeurs', [
            'vendeurs'      => $this->repository->getVendeursPotentiels($filters, $filters['per_page']),
            'filters'       => $filters,
            'familles'      => $this->repository->getDistinctFamilles(),
            'departements'  => $this->repository->getDistinctDepartements(),
            'listing_count' => Cache::remember(CacheKeys::VENDEUR_LISTING_ACTIVE_SIREN_COUNT, CacheKeys::TTL_SHORT, fn () =>
                DB::table('listings')->where('is_active', true)->whereNotNull('siren')->distinct()->count('siren')
            ),
            // Ce que la liste ne montre PAS par défaut. Sans ce nombre, un utilisateur qui cherche
            // une SCI qu'il connaît conclut que la plateforme ne l'a pas. COUNT sur colonne indexée.
            'patrimonial_count' => Cache::remember(CacheKeys::VENDEUR_PATRIMONIAL_COUNT, CacheKeys::TTL_SHORT, fn () =>
                DB::table('vendeur_potentiels')->where('is_patrimonial', 1)->count()
            ),
        ]);
    }

    /**
     * Fiche détail d'un vendeur potentiel.
     *
     * GET /module-vendeur/vendeurs/{siren}
     */
    public function vendeurDetail(string $siren): Response
    {
        $detail = $this->repository->getVendeurDetail($siren);
        abort_if($detail === null, 404);

        return Inertia::render('ModuleVendeur/VendeurDetail', ['vendeur' => $detail]);
    }

    /**
     * Fiche détail d'un acheteur actif.
     *
     * GET /module-vendeur/acquereurs/{siren}
     */
    public function acquereurDetail(string $siren): Response
    {
        $detail = $this->repository->getAcquereurDetail($siren);
        abort_if($detail === null, 404);

        return Inertia::render('ModuleVendeur/AcquereurDetail', ['acquereur' => $detail]);
    }

    /**
     * Page Acheteurs actifs.
     *
     * GET /module-vendeur/acquereurs
     */
    public function acquereurs(Request $request): Response
    {
        $filters = $this->extractAcquereurFilters($request);

        return Inertia::render('ModuleVendeur/Acquereurs', [
            'acquereurs' => $this->repository->getAcquereurs($filters),
            'filters'    => $filters,
            'familles'   => $this->repository->getDistinctFamilles(),
            'year'       => $filters['year'],
        ]);
    }

    /**
     * Page Analyse Module Vendeur.
     *
     * GET /module-vendeur/analyse
     */
    public function analyse(Request $request): Response
    {
        $months = in_array((int) $request->get('months', 12), [6, 12, 24])
            ? (int) $request->get('months', 12) : 12;

        $validFamilles = $this->repository->getDistinctFamilles();
        // Accepte slug ET libellé historique : un signet posé avant la refonte doit continuer
        // de filtrer, pas retomber silencieusement sur « toutes familles ».
        //
        // ⚠️ SEULE page où une famille inconnue retombe volontairement sur « toutes » : la valeur
        //    est réémise dans le `<select>`, et afficher « Toutes familles » au-dessus de zéro
        //    résultat ferait mentir l'écran. Ailleurs, la valeur inconnue est conservée
        //    (`familleFiltre()`) pour rendre le « 0 résultat » attendu.
        $demande       = $this->familleFiltre($request);
        $famille       = in_array($demande, $validFamilles, true) ? $demande : '';

        $aggregates = $this->repository->getAnalyseAggregates($famille);

        return Inertia::render('ModuleVendeur/Analyse', array_merge($aggregates, [
            'carte_data'      => $this->repository->getVendeurGeographicData($famille),
            'signaux_mensuel' => $this->repository->getSignauxMensuel($months, $famille),
            'months'          => $months,
            'familles'        => $validFamilles,
            'famille_ignoree' => $this->familleIgnoree($demande, $famille),
            'filters'         => ['famille' => $famille, 'months' => $months],
            'listings_stats'  => $this->repository->getListingsStats(),
            'ma_news_stats'   => $this->maNewsRepository->getStats(),
        ]));
    }

    /**
     * Vendeurs potentiels géolocalisés pour la carte détaillée (zoom >= 8).
     *
     * GET /api/module-vendeur/companies-map?departments[]=75&departments[]=92
     */
    public function companiesMap(Request $request): JsonResponse
    {
        // Cadre visible (carte d'accueil au zoom ≥ 8) → renvoie les points réellement en vue (sinon cache par dept).
        $bounds      = \App\Support\MapBounds::fromRequest($request);
        $departments = (array) $request->input('departments', []);
        if ($bounds === null) {
            $departments = array_slice($departments, 0, 10);
        }
        $companies   = $this->repository->getVendeurCompaniesMap($departments, $bounds);

        return $this->apiSuccess(['data' => $companies]);
    }

    /**
     * Recherche rapide de vendeurs potentiels — utilisée par le widget du dashboard.
     *
     * GET /api/module-vendeur/search?q=
     */
    public function search(Request $request): JsonResponse
    {
        $q = trim((string) $request->get('q', ''));

        if (mb_strlen($q) < 2) {
            return $this->apiSuccess(['results' => []]);
        }

        $results = $this->repository->searchVendeurs($q);

        return $this->apiSuccess(['results' => $results]);
    }

    /**
     * Page Annonces officielles — plans de cession BODACC + Annonces légales (JAL + Transentreprise).
     *
     * GET /module-vendeur/annonces
     */
    public function annonces(Request $request): Response
    {
        $source    = in_array($request->get('source'), ['bodacc', 'annonces-legales'])
            ? $request->get('source') : 'bodacc';

        $subSource = in_array($request->get('sub_source'), ['jal', 'transentreprise', 'greffe', 'all'])
            ? $request->get('sub_source') : 'all';

        $perPage = in_array((int) $request->get('per_page', 25), [25, 50, 100])
            ? (int) $request->get('per_page', 25) : 25;

        $filters = [
            'search'      => trim((string) $request->get('search', '')),
            'departement' => trim((string) $request->get('departement', '')),
            'famille'     => $this->familleFiltre($request),
            'page'        => max(1, (int) $request->get('page', 1)),
            'source'      => $source,
            'sub_source'  => $subSource,
        ];

        $listingFilters = array_merge($filters, ['sub_source' => $subSource]);

        return Inertia::render('ModuleVendeur/Annonces', [
            'annonces'       => $source === 'bodacc'
                ? $this->repository->getAnnonces($filters, $perPage)
                : ['data' => [], 'total' => 0, 'per_page' => $perPage, 'current_page' => 1, 'last_page' => 1],
            'listings'       => $source === 'annonces-legales'
                ? $this->repository->getListings($listingFilters, $perPage)
                : ['data' => [], 'total' => 0, 'per_page' => $perPage, 'current_page' => 1, 'last_page' => 1],
            'listings_map'       => $source === 'annonces-legales'
                ? $this->repository->getListingsMapData()
                : [],
            'listings_map_items' => $source === 'annonces-legales'
                ? $this->repository->getListingsMapItems()
                : [],
            'filters'        => array_merge($filters, ['per_page' => $perPage]),
            'departements'   => $source === 'bodacc'
                ? $this->repository->getAnnoncesDepartements()
                : $this->repository->getListingsDepartements(),
            'familles'       => $this->repository->getDistinctFamilles(),
        ]);
    }

    /**
     * Page Presse M&A — veille grandes opérations M&A via flux RSS presse économique.
     *
     * GET /module-vendeur/presse-ma
     */
    public function presseMA(Request $request): Response
    {
        $validSources = ['all', 'latribune', 'google_news_ma', 'google_news_opa', 'google_news_pme', 'maddyness'];
        $validTypes   = ['all', 'acquisition', 'fusion', 'cession', 'rachat', 'prise_participation', 'reprise', 'levee_fonds'];

        $filters = [
            'source'         => in_array($request->get('source', 'all'), $validSources, true)
                ? $request->get('source', 'all') : 'all',
            'type_operation' => in_array($request->get('type_operation', 'all'), $validTypes, true)
                ? $request->get('type_operation', 'all') : 'all',
            'search'         => trim((string) $request->get('search', '')),
            'page'           => max(1, (int) $request->get('page', 1)),
            'per_page'       => 20,
            'secteur'        => trim((string) $request->get('secteur', '')),
            'is_pme'         => $request->has('is_pme') && $request->get('is_pme') !== ''
                ? filter_var($request->get('is_pme'), FILTER_VALIDATE_BOOLEAN)
                : null,
        ];

        $maNews = $this->maNewsRepository->getPaginated($filters, $filters['per_page']);
        $stats  = Cache::remember(CacheKeys::MA_NEWS_STATS, CacheKeys::TTL_SHORT, fn () => $this->maNewsRepository->getStats());

        return Inertia::render('ModuleVendeur/PresseMA', [
            'ma_news'  => $maNews,
            'filters'  => $filters,
            'stats'    => $stats,
            'secteurs' => $this->maNewsRepository->getDistinctSecteurs(),
        ]);
    }

    // Private

    /**
     * Famille demandée, normalisée en slug — libellé courant ou historique accepté.
     *
     * ⚠️ Une valeur non résolue est CONSERVÉE telle quelle, jamais vidée : elle ne matchera aucun
     *    slug, ce qui rend le « 0 résultat » attendu. Un `(string) null` retirait le filtre et
     *    faisait passer l'écran de 0 résultat à TOUS — l'inverse du contrat de `resolveFamille()`.
     */
    private function familleFiltre(Request $request): string
    {
        $demande = trim((string) $request->get('famille', ''));

        return $demande === '' ? '' : ($this->naf->resolveFamille($demande) ?? $demande);
    }

    /**
     * Le secteur demandé a été ABANDONNÉ au profit de « toutes familles » — dire lequel et pourquoi.
     *
     * ⚠️ C'est la contrepartie du repli ci-dessus. Le repli reste le bon choix — le `<select>` est à
     *    choix UNIQUE et un parent s'étend en plusieurs filles, donc filtrer sans pouvoir l'afficher
     *    ferait mentir l'écran dans l'autre sens. Mais le faire en SILENCE transforme « montre-moi la
     *    tech » en « montre-moi tout » sans que rien ne l'indique.
     *
     * ⚠️ Les DEUX causes de repli doivent parler, pas seulement l'éclatement. Un slug inconnu
     *    (faute de frappe, secteur supprimé) ne s'étend qu'en lui-même : il n'a aucune fille à
     *    proposer, ce qui l'avait fait sortir en `null` — donc replier en silence, le travers même
     *    que ce bandeau existe pour signaler. Il n'a rien à proposer, il a quand même à prévenir.
     *
     * @return array{demande: string, raison: string, filles: array<int, array{slug: string, label: string}>}|null
     */
    private function familleIgnoree(string $demande, string $retenue): ?array
    {
        if ($demande === '' || $retenue !== '') {
            return null;
        }

        $filles = $this->naf->expandFamille($demande);

        // ⚠️ TROIS cas, pas deux. `getDistinctFamilles()` lit les DONNÉES, pas `config/naf.php` :
        //    une famille parfaitement valide mais sans aucun vendeur retombait ici et s'annonçait
        //    « n'existe pas ». Aucune n'est dans ce cas aujourd'hui (mesuré : 0) — c'est le message
        //    qui serait faux le jour où l'une s'y trouve.
        $raison = match (true) {
            count($filles) > 1                            => 'scindee',
            $this->naf->resolveFamille($demande) !== null => 'absente',
            default                                       => 'inconnue',
        };

        return [
            'demande' => $this->naf->familleLabel($demande),
            'raison'  => $raison,
            'filles'  => $raison === 'scindee'
                ? array_map(
                    fn (string $slug) => ['slug' => $slug, 'label' => $this->naf->familleLabel($slug)],
                    $filles
                )
                : [],
        ];
    }

    private function extractVendeurFilters(Request $request): array
    {
        $sortBy  = in_array($request->get('sort_by'), ['raison_sociale', 'nb_signaux', 'dernier_signal', 'age_dirigeant', 'score'])
            ? $request->get('sort_by') : 'nb_signaux';
        $sortDir = $request->get('sort_dir', 'desc') === 'asc' ? 'asc' : 'desc';
        $perPage = in_array((int) $request->get('per_page', 25), [25, 50, 100])
            ? (int) $request->get('per_page', 25) : 25;

        return [
            'famille'        => $this->familleFiltre($request),
            'departement'    => $request->get('departement', ''),
            'age_min'        => $request->get('age_min') !== null ? (int) $request->get('age_min') : null,
            'age_max'        => $request->get('age_max') !== null ? (int) $request->get('age_max') : null,
            'nb_signaux_min' => $request->get('nb_signaux_min') !== null ? (int) $request->get('nb_signaux_min') : null,
            'has_score'      => filter_var($request->get('has_score', false), FILTER_VALIDATE_BOOLEAN),
            'has_listing'    => filter_var($request->get('has_listing', false), FILTER_VALIDATE_BOOLEAN),
            // Sociétés de détention : écartées par défaut, rappelables. Cf. `SocietePatrimoniale`.
            'include_patrimonial' => filter_var($request->get('include_patrimonial', false), FILTER_VALIDATE_BOOLEAN),
            'search'         => trim((string) $request->get('search', '')),
            'page'           => max(1, (int) $request->get('page', 1)),
            'sort_by'        => $sortBy,
            'sort_dir'       => $sortDir,
            'per_page'       => $perPage,
        ];
    }

    private function extractAcquereurFilters(Request $request): array
    {
        $year        = in_array((int) $request->get('year', 2025), [2024, 2025])
            ? (int) $request->get('year', 2025) : 2025;
        $typePersonne = in_array($request->get('type_personne', ''), ['pm', 'pi', 'pp'])
            ? $request->get('type_personne') : '';
        $sortBy      = in_array($request->get('sort_by'), ['nom', 'count', 'derniere_acquisition'])
            ? $request->get('sort_by') : 'count';
        $sortDir     = $request->get('sort_dir', 'desc') === 'asc' ? 'asc' : 'desc';
        $perPage     = in_array((int) $request->get('per_page', 25), [25, 50, 100])
            ? (int) $request->get('per_page', 25) : 25;
        $minCount    = $request->get('min_count') !== null ? max(1, (int) $request->get('min_count')) : 1;

        return [
            'year'          => $year,
            'famille'       => $this->familleFiltre($request),
            'type_personne' => $typePersonne,
            'departement'   => trim((string) $request->get('departement', '')),
            'min_count'     => $minCount,
            'sort_by'       => $sortBy,
            'sort_dir'      => $sortDir,
            'per_page'      => $perPage,
            'page'          => max(1, (int) $request->get('page', 1)),
        ];
    }
}
