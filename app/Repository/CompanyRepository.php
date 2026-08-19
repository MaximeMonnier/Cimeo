<?php

namespace App\Repository;

use App\DTO\Company\CompanyDto;
use App\Models\Company;
use App\Models\Favorite;
use App\Models\ScanHistory;
use App\Services\Company\CompanyQualifier;
use App\Services\NafService;
use App\Support\CacheKeys;
use App\Support\TrancheEffectif;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CompanyRepository
{
    public function __construct(
        protected CompanyQualifier $qualifier,
        protected NafService $nafService,
    ) {
    }

    public function getTopOpportunities(int $limit = 10): Collection
    {
        return Company::query()
            ->whereHas('opportunityScore')
            ->with(['opportunityScore', 'valuation'])
            ->join('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
            ->orderByDesc('opportunity_scores.score')
            ->limit($limit)
            ->select('companies.*')
            ->get();
    }

    // Dashboard (/) — OPT-R1
    // Le calcul (~1 s : agrégation companies + scores) est sorti de la requête HTTP.
    // Réchauffé hors requête par la commande `dashboard:warm` (cron 30 min, TTL 90 min)
    // → l'utilisateur ne tombe jamais sur un cache vide. Voir OPTIMISATION.md §16.

    /**
     * KPIs du Dashboard (total entreprises/cibles/scorées/valorisées, stats de score,
     * derniers scans). Cache::remember interne — clé CacheKeys::DASHBOARD_STATS.
     */
    public function getDashboardStats(): array
    {
        return Cache::remember(CacheKeys::DASHBOARD_STATS, CacheKeys::DASHBOARD_TTL, function () {
            // Agrégation companies + relations en une seule passe — PATTERNS.md §6
            $row = DB::selectOne("
                SELECT
                    SUM(c.deleted_at IS NULL AND c.source = 'bodacc')                AS total_companies,
                    SUM(c.deleted_at IS NULL AND c.is_target = 1)                    AS total_targets,
                    SUM(c.deleted_at IS NULL AND c.health_status = 'liquidation')    AS liquidations,
                    SUM(c.deleted_at IS NULL AND os.company_id IS NOT NULL)          AS total_scored,
                    SUM(c.deleted_at IS NULL AND cv.company_id IS NOT NULL)          AS total_valuations
                FROM companies c
                LEFT JOIN (SELECT DISTINCT company_id FROM opportunity_scores) os ON os.company_id = c.id
                LEFT JOIN (SELECT DISTINCT company_id FROM company_valuations)  cv ON cv.company_id = c.id
            ");

            // Stats de score — table légère, passe séparée
            $scoreRow = DB::selectOne("
                SELECT
                    AVG(os.score)               AS avg_score,
                    SUM(os.level = 'excellent') AS excellent_count,
                    SUM(os.level = 'good')      AS good_count
                FROM opportunity_scores os
                INNER JOIN companies c ON c.id = os.company_id
                WHERE c.deleted_at IS NULL
            ");

            $recentScans = ScanHistory::latest('started_at')
                ->take(5)
                ->get(['id', 'started_at', 'sirens_detected', 'companies_synced', 'status'])
                ->map(fn ($scan) => [
                    'id'                     => $scan->id,
                    'created_at'             => $scan->started_at,
                    'total_siren_detected'   => $scan->sirens_detected,
                    'companies_synchronized' => $scan->companies_synced,
                    'status'                 => $scan->status,
                ]);

            return [
                'total_companies'  => (int) ($row->total_companies ?? 0),
                'total_targets'    => (int) ($row->total_targets ?? 0),
                'total_scored'     => (int) ($row->total_scored ?? 0),
                'total_valuations' => (int) ($row->total_valuations ?? 0),
                'avg_score'        => $scoreRow->avg_score ?? 0,
                'excellent_count'  => (int) ($scoreRow->excellent_count ?? 0),
                'good_count'       => (int) ($scoreRow->good_count ?? 0),
                'liquidations'     => (int) ($row->liquidations ?? 0),
                'recent_scans'     => $recentScans,
            ];
        });
    }

    /**
     * Top 10 opportunités (sans `is_favorite` — donnée per-visiteur injectée hors cache
     * par le controller). Cache::remember interne — clé CacheKeys::DASHBOARD_TOP_OPPORTUNITIES.
     */
    public function getDashboardTopOpportunities(): array
    {
        return Cache::remember(CacheKeys::DASHBOARD_TOP_OPPORTUNITIES, CacheKeys::DASHBOARD_TTL, function () {
            return $this->getTopOpportunities(10)
                ->map(fn ($c) => [
                    'id'                => $c->id,
                    'siren'             => $c->siren,
                    'name'              => $c->name,
                    'city'              => $c->city,
                    'naf_code'          => $c->naf_code,
                    'ape_label'         => $c->ape_label,
                    'effectifs'         => $c->effectifs,
                    'opportunity_score' => $c->opportunityScore ? [
                        'score'       => $c->opportunityScore->score,
                        'level'       => $c->opportunityScore->level,
                        'level_label' => $c->opportunityScore->level_label,
                    ] : null,
                ])
                ->values()
                ->all();
        });
    }

    public function getDistinctSectors(bool $onlyScoredCompanies = false): \Illuminate\Support\Collection
    {
        // `value` = slug (ce qui part en filtre), `label` = ce qui s'affiche. Le catch-all est
        // exclu : ce n'est pas un secteur qu'on choisit, c'est le repli.
        $catchAll = $this->nafService->catchAll();

        return collect($this->nafService->allFamilles())
            ->reject(fn ($label, $slug) => $slug === $catchAll)
            ->map(fn ($label, $slug) => ['value' => $slug, 'label' => $label])
            ->values();
    }

    public function getDistinctDepartments(bool $onlyScoredCompanies = false): \Illuminate\Support\Collection
    {
        return Company::query()
            ->when($onlyScoredCompanies, fn($q) => $q->whereHas('opportunityScore'))
            ->whereNotNull('postal_code')
            ->select(DB::raw('SUBSTRING(postal_code, 1, 2) as dept'))
            ->distinct()
            ->orderBy('dept')
            ->get()
            ->pluck('dept')
            ->filter()
            ->values();
    }

    // Liste générale d'entreprises

    /**
     * Liste paginée de toutes les entreprises (vue "Toutes les entreprises").
     * Filtres supportés : search, health_status, is_target, naf_search, departments[],
     *                     effectifs_min, effectifs_max, sort_by, sort_order, per_page.
     */
    public function getPaginatedCompanies(array $filters, string $sortBy = 'name', string $sortOrder = 'asc', int $perPage = 20): LengthAwarePaginator
    {
        $query = Company::query();

        if (!empty($filters['search'])) {
            $search = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($filters['search']));
            if ($search !== '') {
                $query->where(fn($q) => $q
                    ->where('name', 'LIKE', "%{$search}%")
                    ->orWhere('siren', 'LIKE', "%{$search}%")
                    ->orWhere('activity', 'LIKE', "%{$search}%")
                    ->orWhere('ape_label', 'LIKE', "%{$search}%")
                    ->orWhere('address', 'LIKE', "%{$search}%")
                    ->orWhere('category', 'LIKE', "%{$search}%")
                );
            }
        }

        if (!empty($filters['health_status'])) {
            $query->whereIn('health_status', (array) $filters['health_status']);
        }

        if (isset($filters['is_target']) && $filters['is_target'] !== '') {
            $query->where('is_target', $filters['is_target'] === 'true' || $filters['is_target'] === '1');
        }

        // ⚠️ On normalise la SAISIE, jamais la colonne : un `REPLACE(naf_code,…)` dans le OR
        // suffit à faire renoncer MySQL à l'index. Cf. PATTERNS.md §6 Technique 5.
        if (!empty($filters['naf_search'])) {
            $naf = $this->nafService->toCanonical($filters['naf_search']);

            if ($naf !== null) {
                $query->where('naf_code', 'LIKE', addcslashes($naf, '\\%_') . '%');
            }
        }

        if (!empty($filters['departments'])) {
            $depts = (array) $filters['departments'];
            $query->where(function ($q) use ($depts) {
                foreach ($depts as $dept) {
                    $q->orWhere('postal_code', 'LIKE', $dept . '%');
                }
            });
        }

        if ($this->hasValidNumericFilter($filters, 'effectifs_min')) {
            $query->where('effectifs', '>=', $filters['effectifs_min']);
        }

        if ($this->hasValidNumericFilter($filters, 'effectifs_max')) {
            $query->where('effectifs', '<=', $filters['effectifs_max']);
        }

        $allowedSort = ['name', 'city', 'effectifs', 'created_at'];
        $sortBy      = in_array($sortBy, $allowedSort, true) ? $sortBy : 'name';
        $sortOrder   = $sortOrder === 'desc' ? 'desc' : 'asc';

        // Pousser les noms non-diffusables ([ND], [NON-DIFFUSIBLE], tout [xxx], vide/null) en fin de liste.
        // Le CASE WHEN force un filesort MySQL — augmenter le sort_buffer_size de session pour éviter
        // l'erreur HY001 (Out of sort memory) sur les grandes tables (33k+ lignes, sort_buffer=256KB par défaut).
        if (DB::getDriverName() === 'mysql') {
            DB::statement('SET SESSION sort_buffer_size = 33554432'); // 32 MB pour ce filesort
        }
        $query->orderByRaw("CASE WHEN name IS NULL OR name = '' OR name LIKE '[%]' THEN 1 ELSE 0 END ASC");

        return $query->orderBy($sortBy, $sortOrder)->paginate($perPage);
    }

    // Opportunités

    /**
     * Vérifie si un filtre numérique est présent et non vide.
     * Contrairement à empty(), renvoie true pour la valeur 0.
     */
    private function hasValidNumericFilter(array $filters, string $key): bool
    {
        return array_key_exists($key, $filters)
            && $filters[$key] !== null
            && $filters[$key] !== '';
    }

    /**
     * Query de base avec les 13 filtres appliqués.
     * Prend un tableau de filtres validés (pas de Request HTTP).
     */
    private function buildOpportunityQuery(array $filters): Builder
    {
        $query = Company::query()
            ->with(['opportunityScore', 'valuation'])
            ->withCount('financialData');

        // Carte d'accueil — couche « Reprises » EXHAUSTIVE : toutes les entreprises en procédure
        // (is_target), scorées OU NON (score affiché « — » côté front). Opt-in via `include_unscored`,
        // activé uniquement par CarteController. Les autres consommateurs (page Opportunités, export
        // CSV, stats) gardent le comportement par défaut : seulement les entreprises scorées.
        if (! empty($filters['include_unscored'])) {
            $query->where('is_target', true);
        } else {
            $query->whereHas('opportunityScore');
        }

        if ($this->hasValidNumericFilter($filters, 'score_min')) {
            $query->whereHas('opportunityScore', fn($q) => $q->where('score', '>=', $filters['score_min']));
        }

        if ($this->hasValidNumericFilter($filters, 'score_max')) {
            $query->whereHas('opportunityScore', fn($q) => $q->where('score', '<=', $filters['score_max']));
        }

        if (!empty($filters['level'])) {
            $levels = (array) $filters['level'];
            $query->whereHas('opportunityScore', fn($q) => $q->whereIn('level', $levels));
        }

        if (!empty($filters['naf_search'])) {
            // Accepte un code unique (string) OU plusieurs codes (array) — OR de LIKE pour chaque code.
            $nafs = array_filter(array_map(
                fn ($n) => $this->nafService->toCanonical($n),
                (array) $filters['naf_search']
            ));

            if (!empty($nafs)) {
                $query->where(function ($q) use ($nafs) {
                    foreach ($nafs as $naf) {
                        $q->orWhere('naf_code', 'LIKE', addcslashes($naf, '\\%_') . '%');
                    }
                });
            }
        }

        // Filtre par famille NAF (carte d'accueil) — même expression que getCarteOpportunites
        // (NafService::buildFamilleSQL) → la table reste cohérente avec les cercles de la carte.
        // Accepte une famille unique (string) OU plusieurs familles (array) → IN().
        if (!empty($filters['famille'])) {
            $familleSql = $this->nafService->buildFamilleSQL('companies.naf_code');
            $familles   = array_values((array) $filters['famille']);
            $ph         = implode(',', array_fill(0, count($familles), '?'));
            $query->whereRaw("({$familleSql}) IN ({$ph})", $familles);
        }

        if (!empty($filters['departments'])) {
            $depts = (array) $filters['departments'];
            $query->where(function ($q) use ($depts) {
                foreach ($depts as $dept) {
                    $q->orWhere('postal_code', 'LIKE', $dept . '%');
                }
            });
        }

        // Filtre de fraîcheur (carte d'accueil) — `since_days` (7/30/90/365) sur procedure_date.
        // Distinct de `procedure_freshness` (3/6/12 mois). NULL procedure_date exclu quand actif.
        if ($cutoff = \App\Support\Freshness::cutoffFor($filters['since_days'] ?? null)) {
            $query->where('procedure_date', '>=', $cutoff);
        }

        if ($this->hasValidNumericFilter($filters, 'effectifs_min')) {
            $query->where('effectifs', '>=', $filters['effectifs_min']);
        }

        if ($this->hasValidNumericFilter($filters, 'effectifs_max')) {
            $query->where('effectifs', '<=', $filters['effectifs_max']);
        }

        // ⚠️ Plafond de plausibilité : une borne posée exclut aussi les valeurs corrompues, au même
        //    titre que les inconnues (`0`). La tranche haute du front est OUVERTE (« 250 et plus »,
        //    aucun maximum) — sans cette garde elle ramenait une boulangerie à 250 001 salariés,
        //    affichée « — » par `plausibleEffectifs()`. Filtre et affichage doivent lire la donnée
        //    de la même façon.
        if ($this->hasValidNumericFilter($filters, 'effectifs_min')
            || $this->hasValidNumericFilter($filters, 'effectifs_max')) {
            $query->where('effectifs', '<=', TrancheEffectif::maxPlausible());
        }

        // Tranche d'âge du dirigeant (carte d'accueil) — opt-in, source `company_officers.birth_date`
        // (import INPI RNE, couverture 89 % des reprises).
        //
        // ⚠️ Le filtre porte sur la colonne `birth_date` convertie en fenêtre de dates, jamais sur
        //    une expression `YEAR(CURDATE()) - YEAR(birth_date)` : l'index couvrant
        //    `co_company_birth_active_idx` ne serait plus utilisable (PATTERNS.md §6 Technique 5).
        //    Mesuré sur la tranche 60-70 : 313 ms sans index → 116 ms avec, EXPLAIN `Using index`.
        //
        // ⚠️ Sémantique d'absence, identique à `VendeurRepository` : un dirigeant sans date de
        //    naissance est EXCLU dès qu'une borne d'âge est posée. C'est la même règle que le filtre
        //    effectifs — on ne mélange pas des lignes conformes au filtre et des lignes inconnues.
        [$bornBefore, $bornAfter] = \App\Support\AgeDirigeant::birthDateWindow(
            $this->hasValidNumericFilter($filters, 'age_min') ? (int) $filters['age_min'] : null,
            $this->hasValidNumericFilter($filters, 'age_max') ? (int) $filters['age_max'] : null,
        );

        if ($bornBefore !== null || $bornAfter !== null) {
            $query->whereExists(function ($q) use ($bornBefore, $bornAfter) {
                $q->from('company_officers')
                    ->whereColumn('company_officers.company_id', 'companies.id')
                    ->where('company_officers.is_active', true)
                    ->whereNotNull('company_officers.birth_date');

                if ($bornBefore !== null) {
                    $q->where('company_officers.birth_date', '<=', $bornBefore);
                }
                if ($bornAfter !== null) {
                    $q->where('company_officers.birth_date', '>', $bornAfter);
                }
            });
        }

        if (!empty($filters['health_status'])) {
            $query->whereIn('health_status', (array) $filters['health_status']);
        }

        if ($this->hasValidNumericFilter($filters, 'valuation_min')) {
            $query->whereHas('valuation', fn($q) => $q->where('valuation_median', '>=', $filters['valuation_min']));
        }

        if ($this->hasValidNumericFilter($filters, 'valuation_max')) {
            $query->whereHas('valuation', fn($q) => $q->where('valuation_median', '<=', $filters['valuation_max']));
        }

        if (($filters['has_valuation'] ?? null) === 'true') {
            $query->whereHas('valuation');
        }

        if (($filters['has_financial_data'] ?? null) === 'true') {
            $query->whereHas('financialData');
        }

        if (($filters['has_public_contracts'] ?? null) === 'true') {
            $query->whereHas('publicContracts');
        }

        if (!empty($filters['procedure_freshness'])) {
            $cutoff = match ($filters['procedure_freshness']) {
                '3months' => now()->subMonths(3),
                '6months' => now()->subMonths(6),
                '1year'   => now()->subYear(),
                default   => null,
            };
            if ($cutoff) {
                $query->where('procedure_date', '>=', $cutoff);
            }
        }

        if (!empty($filters['favorites_only']) && $filters['favorites_only'] === 'true' && !empty($filters['_visitor_id'])) {
            $visitorId = $filters['_visitor_id'];
            $query->whereHas('favorites', fn($q) => $q->where('session_id', $visitorId));
        }

        if (!empty($filters['search'])) {
            $search = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($filters['search']));
            if ($search !== '') {
                $query->where(fn($q) => $q
                    ->where('name', 'LIKE', "%{$search}%")
                    ->orWhere('siren', 'LIKE', "%{$search}%")
                    ->orWhere('city', 'LIKE', "%{$search}%")
                );
            }
        }

        // Filtre « Plan de cession ouvert » — opt-in. Le set de SIREN est fourni par le caller
        // (VendeurRepository::getPlanCessionSirens) via `plan_cession_sirens` pour éviter un couplage
        // CompanyRepository → VendeurRepository. whereIn([]) → aucun résultat (cohérent).
        if (filter_var($filters['plan_cession_only'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->whereIn('companies.siren', (array) ($filters['plan_cession_sirens'] ?? []));
        }

        return $query;
    }

    /**
     * Liste paginée des opportunités avec tri.
     */
    public function getPaginatedOpportunities(array $filters, string $sortBy = 'score', string $sortOrder = 'desc', int $perPage = 20): LengthAwarePaginator
    {
        $query = $this->buildOpportunityQuery($filters);

        // ⚠️ Chaque branche se termine par un tie-break `companies.siren` : sans lui, MySQL rend les
        //    ex-aequo dans un ordre non garanti, qui peut changer d'une taille de page à l'autre —
        //    la même entreprise apparaît alors sur deux pages consécutives et une autre disparaît.
        //    Visible dès qu'un critère a beaucoup d'ex-aequo (tri par valorisation : ~15 700 reprises
        //    sans valorisation) et indispensable à la fusion multi-couches de la carte d'accueil.
        // Avec `include_unscored` (carte d'accueil), les reprises non scorées doivent rester dans
        // la liste : tri `score` via LEFT JOIN (vs INNER JOIN par défaut) + NULLs poussés en fin.
        $includeUnscored = ! empty($filters['include_unscored']);

        if ($sortBy === 'score') {
            if ($includeUnscored) {
                $query->leftJoin('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
                      ->orderByRaw('opportunity_scores.score IS NULL') // non scorées toujours en fin
                      ->orderBy('opportunity_scores.score', $sortOrder)
                      ->orderBy('companies.siren')
                      ->select('companies.*');
            } else {
                $query->join('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
                      ->orderBy('opportunity_scores.score', $sortOrder)
                      ->orderBy('companies.siren')
                      ->select('companies.*');
            }
        } elseif ($sortBy === 'valuation') {
            // Valorisation absente sur ~44 % des reprises (15 671 / 35 253) : poussée en fin dans
            // les DEUX sens, sinon un tri croissant ouvre sur une page entière de « — ».
            // ⚠️ Cette convention est un INVARIANT de la fusion multi-couches de la carte d'accueil
            //    (`CarteController::sortValue`) : y déroger — un `COALESCE(…, -1)` par exemple —
            //    désynchronise le k-way merge et fait réapparaître des doublons entre les pages.
            $query->leftJoin('company_valuations', 'companies.id', '=', 'company_valuations.company_id')
                  ->orderByRaw('company_valuations.valuation_median IS NULL asc')
                  ->orderBy('company_valuations.valuation_median', $sortOrder)
                  ->orderBy('companies.siren')
                  ->select('companies.*');
        } elseif ($sortBy === 'effectifs') {
            // `0` vaut « non renseigné » sur ce stock (19 327 / 35 253) au même titre que NULL — le
            // front affiche « — » dans les deux cas. Les deux sont donc poussés en fin dans les DEUX
            // sens. Même convention que `VendeurRepository::applyVendeurSort` (branche `effectifs`).
            //
            // ⚠️ Le PLAFOND de plausibilité entre dans la même garde. `plausibleEffectifs()` rend
            //    « — » au-dessus de la tranche INSEE la plus haute : sans lui ici, les 24 reprises
            //    à 250 001 salariés (dont une boulangerie) trustaient la première page du tri
            //    décroissant, toutes affichées vides. Ce qui est invisible ne classe pas.
            $query->orderByRaw(
                '(companies.effectifs IS NULL OR companies.effectifs = 0 OR companies.effectifs > ?) asc',
                [TrancheEffectif::maxPlausible()]
            )
                  ->orderBy('companies.effectifs', $sortOrder)
                  ->orderBy('companies.siren');
        } elseif ($sortBy === 'famille') {
            // Tri sur la FAMILLE NAF (libellé affiché), pas sur le code : trier sur `naf_code`
            // classerait « 01.11Z » avant « 62.01Z » sans rapport avec l'ordre alphabétique des
            // libellés, donc sans rapport avec ce que l'utilisateur voit dans la colonne.
            // ⚠️ Expression non indexable (filesort ~35k lignes) — acceptable car déclenchée
            //    par un clic explicite sur l'en-tête. Cf. PATTERNS.md §6 Technique 6.
            // ⚠️ Seule branche de cette méthode à interpoler la direction dans du SQL brut : les
            //    autres passent par orderBy(), que Laravel valide. On normalise donc ici plutôt que
            //    de dépendre de la validation de chaque appelant (aujourd'hui correcte, mais un
            //    futur appelant qui l'oublierait ouvrirait une injection).
            $dir        = strtolower($sortOrder) === 'asc' ? 'asc' : 'desc';
            // `emit: 'label'` — le tri porte sur le libellé AFFICHÉ. Trier sur le slug
            // classerait « commerce_alimentaire » avant « commerce_distribution », alors que
            // l'utilisateur lit « Commerce & Distribution » puis « Commerce alimentaire ».
            $familleSql = $this->nafService->buildFamilleSQL('companies.naf_code', 'label');
            $query->orderByRaw("({$familleSql}) {$dir}")
                  ->orderBy('companies.siren');
        } elseif (in_array($sortBy, ['name', 'city'], true)) {
            // Colonnes texte : valeurs inexploitables TOUJOURS en fin, quel que soit le sens —
            // vides ET non diffusibles ([ND], [NON-DIFFUSIBLE]…). Sinon un tri ascendant ouvre sur
            // une page de « — » ([ précède A en ASCII). Même convention que `getPaginatedCompanies()`.
            $query->orderByRaw("(companies.{$sortBy} IS NULL OR companies.{$sortBy} = '' OR companies.{$sortBy} LIKE '[%') asc")
                  ->orderBy($sortBy, $sortOrder)
                  ->orderBy('companies.siren');
        } else {
            $query->orderBy($sortBy, $sortOrder)
                  ->orderBy('companies.siren');
        }

        $companies = $query->paginate($perPage);

        if (!empty($filters['_visitor_id'])) {
            $currentPageCompanyIds = $companies->getCollection()->pluck('id');

            $favorites = Favorite::where('session_id', $filters['_visitor_id'])
                ->whereIn('company_id', $currentPageCompanyIds)
                ->get()
                ->keyBy('company_id');

            $companies->getCollection()->transform(function ($company) use ($favorites) {
                $fav = $favorites->get($company->id);
                $company->is_favorite = !is_null($fav);
                $company->favorite_note = $fav?->notes;
                return $company;
            });
        }

        // Flag « plan de cession ouvert » par ligne — set fourni par le caller (lookup O(1)).
        if (! empty($filters['plan_cession_sirens'])) {
            $planSet = array_flip((array) $filters['plan_cession_sirens']);
            $companies->getCollection()->transform(function ($company) use ($planSet) {
                $company->has_plan_cession = isset($planSet[$company->siren]);
                return $company;
            });
        }

        return $companies;
    }

    /**
     * Builder prêt pour le streaming CSV (sans pagination).
     */
    public function getOpportunitiesForExport(array $filters): Builder
    {
        return $this->buildOpportunityQuery($filters);
    }

    /**
     * KPIs globaux pour la page Opportunités — Pattern 6 : 2 requêtes au lieu de 6.
     */
    public function getOpportunitiesStats(): array
    {
        // Requête 1 — companies scorées + relations (une seule passe avec LEFT JOINs DISTINCT)
        $cutoff = now()->subMonths(3)->toDateString();
        $row = DB::selectOne("
            SELECT
                COUNT(*)                                                       AS total,
                SUM(cv.company_id IS NOT NULL)                                 AS with_valuation,
                SUM(fd.company_id IS NOT NULL)                                 AS with_financial_data,
                SUM(c.procedure_date >= :cutoff)                               AS recent_3months
            FROM companies c
            INNER JOIN opportunity_scores os ON os.company_id = c.id
            LEFT JOIN (SELECT DISTINCT company_id FROM company_valuations) cv  ON cv.company_id = c.id
            LEFT JOIN (SELECT DISTINCT company_id FROM financial_data WHERE source = 'pappers') fd ON fd.company_id = c.id
            WHERE c.deleted_at IS NULL
        ", ['cutoff' => $cutoff]);

        // Requête 2 — score moyen + répartition par niveau (table légère)
        $scoreRow = DB::selectOne("
            SELECT
                AVG(os.score)               AS avg_score,
                SUM(os.level = 'excellent') AS excellent,
                SUM(os.level = 'good')      AS good,
                SUM(os.level = 'medium')    AS medium,
                SUM(os.level = 'low')       AS low
            FROM opportunity_scores os
            INNER JOIN companies c ON c.id = os.company_id
            WHERE c.deleted_at IS NULL
        ");

        return [
            'total'               => (int) ($row->total ?? 0),
            'by_level'            => [
                'excellent' => (int) ($scoreRow->excellent ?? 0),
                'good'      => (int) ($scoreRow->good ?? 0),
                'medium'    => (int) ($scoreRow->medium ?? 0),
                'low'       => (int) ($scoreRow->low ?? 0),
            ],
            'with_valuation'      => (int) ($row->with_valuation ?? 0),
            'with_financial_data' => (int) ($row->with_financial_data ?? 0),
            'avg_score'           => round((float) ($scoreRow->avg_score ?? 0), 1),
            'recent_3months'      => (int) ($row->recent_3months ?? 0),
        ];
    }

    // Pipeline BODACC

    public function upsertFromDto(CompanyDto $dto): Company
    {
        // 1. Sauvegarde de l'entreprise
        $company = Company::withTrashed()->updateOrCreate(
            ['siren' => $dto->siren],
            [
                'name' => $dto->name,
                'activity' => $dto->activity,
                'category' => $dto->category,
                'effectifs' => $dto->effectifs,
                'creation_date' => $dto->creationDate,
                'address' => $dto->address,
                'status' => $dto->status,
                'ape_label' => $dto->apeLabel,
                'postal_code' => $dto->postalCode,
                'city' => $dto->city,
                'naf_code' => $dto->nafCode,
            ]
        );

        // Restaurer si l'entreprise avait été soft-deleted
        if ($company->trashed()) {
            $company->restore();
        }

        // 2. Sauvegarde des annonces BODACC — uniquement les procédures collectives
        foreach ($dto->annonces as $annonce) {
            // Qualifier l'annonce avant de décider de la stocker
            $announcementQualification = $this->qualifier->qualifyAnnouncement(
                $annonce->type,
                $annonce->content,
                $annonce->typeLib,
                $annonce->familleLib
            );

            // Ignorer les annonces non pertinentes (modifications, immatriculations, ventes…)
            if (!$announcementQualification['is_collective_procedure']) {
                continue;
            }

            // Génération d'un external_id unique basé sur les données de l'annonce
            $externalId = md5($annonce->type . $annonce->date . $annonce->content);

            $company->bodaccAnnouncements()->updateOrCreate(
                ['external_id' => $externalId],
                [
                    'title' => $annonce->type,
                    'content' => $annonce->content,
                    'date' => $annonce->date,
                    'announcement_type' => $annonce->type,
                    'journal' => $annonce->journal,
                    'is_collective_procedure' => $announcementQualification['is_collective_procedure'],
                    'category' => $announcementQualification['category'],
                ]
            );
        }

        // 3. Qualifier l'entreprise globalement
        $qualification = $this->qualifier->qualifyFromBodacc($dto->bodaccData);
        $this->qualifier->updateCompanyStatus($company, $qualification);

        return $company->fresh(['bodaccAnnouncements' => fn($q) => $q->where('is_collective_procedure', true)->orderBy('date', 'desc')]);
    }

    /**
     * Retourne les coordonnées géocodées (latitude/longitude) des entreprises identifiées par leur SIREN.
     * Résultat indexé par SIREN — seules les lignes avec lat+lng renseignées sont retournées.
     * Utilisé par CarteController::attachCoords() pour enrichir les lignes du tableau de la carte.
     *
     * @param  string[]  $sirens
     * @return \Illuminate\Support\Collection<string, object>
     */
    public function getCoordsBySirens(array $sirens): \Illuminate\Support\Collection
    {
        return DB::table('companies')
            ->whereIn('siren', $sirens)
            ->whereNull('deleted_at')
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->get(['siren', 'latitude', 'longitude'])
            ->keyBy('siren');
    }

    /**
     * Nombre d'opportunités correspondant aux filtres, sans pagination ni tri.
     *
     * ⚠️ Ne PAS compter via `getPaginatedOpportunities(perPage: 1)` : cela paierait le tri complet
     * (LEFT JOIN `opportunity_scores` + filesort sur 35 000 lignes) pour un simple total —
     * mesuré 327 ms contre 26 ms ici.
     */
    public function countOpportunities(array $filters): int
    {
        return $this->buildOpportunityQuery($filters)->count();
    }

    /**
     * Dirigeants actifs (nom, fonction, date de naissance) indexés par SIREN — une requête pour
     * toute une page. Source : `company_officers` (import INPI RNE), couverture 89 % des reprises.
     *
     * ⚠️ Renvoie TOUS les dirigeants datés d'un SIREN, pas un seul : le choix de celui à afficher
     *    dépend de la tranche d'âge filtrée, il appartient donc à l'appelant
     *    (`CarteController::attachDirigeants`).
     * ⚠️ Attaché APRÈS la pagination → colonne non triable, absente de `CarteController::SORTABLE`.
     *
     * @return \Illuminate\Support\Collection<string, \Illuminate\Support\Collection>
     */
    public function getActiveOfficersBySirens(array $sirens): \Illuminate\Support\Collection
    {
        if (empty($sirens)) {
            return collect();
        }

        return DB::table('companies')
            ->join('company_officers', 'company_officers.company_id', '=', 'companies.id')
            ->whereIn('companies.siren', $sirens)
            ->whereNull('companies.deleted_at')
            ->where('company_officers.is_active', true)
            ->whereNotNull('company_officers.birth_date')
            ->get([
                'companies.siren',
                'company_officers.name',
                'company_officers.role',
                'company_officers.birth_date',
            ])
            ->groupBy('siren');
    }

    /**
     * Dernier exercice comptable connu (CA + année) par SIREN, indexé par SIREN. Seules les
     * lignes avec un `revenue` renseigné sont retournées.
     *
     * ⚠️ `financial_data` porte un exercice par ligne, sans garantie d'ordre : le `fiscal_year`
     * max est retenu côté PHP — un `MAX()` SQL ne permettrait pas de rapporter l'année ET le CA
     * du MÊME exercice.
     *
     * @param  string[]  $sirens
     * @return \Illuminate\Support\Collection<string, object>
     */
    public function getLatestFinancialsBySirens(array $sirens): \Illuminate\Support\Collection
    {
        if (empty($sirens)) {
            return collect();
        }

        return DB::table('companies')
            ->join('financial_data', 'financial_data.company_id', '=', 'companies.id')
            ->whereIn('companies.siren', $sirens)
            ->whereNull('companies.deleted_at')
            ->whereNotNull('financial_data.revenue')
            ->get([
                'companies.siren',
                'financial_data.revenue',
                'financial_data.fiscal_year',
            ])
            ->groupBy('siren')
            ->map(fn ($rows) => $rows->sortByDesc('fiscal_year')->first());
    }

    /**
     * Ce SIREN est-il déjà connu de la plateforme, et à quel titre ?
     *
     * Alimente la seule passerelle du Module « Entreprises actives » vers les modules qui
     * qualifient. Renvoie des BOOLÉENS et un nom, jamais un score ni un niveau : la fiche
     * du marché actif dit qu'une qualification existe ailleurs, elle ne la reproduit pas.
     *
     * ⚠️ Le lien qui en découle ne doit JAMAIS être affiché « au cas où ». `CompanyController::show()`
     * synchronise via l'API SIRENE tout SIREN absent de `companies` : un lien inconditionnel depuis
     * les 4,3 M de lignes de `sirene_entreprises` ferait de la fiche une machine à créer des lignes
     * `companies` et à saturer le quota INSEE (30 req/min). D'où `is_known` — l'appelant n'affiche
     * la passerelle que sur présence avérée.
     *
     * Trois sondes, chacune sur une clé unique ou indexée. Pas de cache : une clé par SIREN sur
     * 4,3 M de valeurs coûterait plus qu'elle ne rapporte.
     *
     * ⚠️ `health_status` n'est délibérément PAS remonté : ce serait une couleur de santé sur une
     * fiche qui n'en porte pas. La nature de la procédure se lit sur la fiche Reprise, au bout
     * du lien.
     *
     * ⚠️ `in_companies` est distinct d'`is_known` : un SIREN peut n'être connu que par une annonce
     * de cession ou par `vendeur_potentiels`, sans ligne `companies`. C'est ce booléen — et lui
     * seul — qui autorise un lien vers `/entreprise/{siren}` ; `is_known` ne suffit pas, sinon on
     * retomberait dans l'auto-synchronisation décrite plus haut.
     *
     * @return array{is_known: bool, in_companies: bool, name: ?string, is_target: bool,
     *               is_vendeur: bool, has_active_listing: bool}
     */
    public function getPlatformPresence(string $siren): array
    {
        $row = DB::table('companies')
            ->where('companies.siren', $siren)
            ->whereNull('companies.deleted_at')
            ->selectRaw('companies.name, companies.is_target')
            ->first();

        $isVendeur = DB::table('vendeur_potentiels')->where('siren', $siren)->exists();
        $hasListing = DB::table('listings')
            ->where('siren', $siren)
            ->where('is_active', true)
            ->exists();

        return [
            // Un vendeur potentiel n'a pas toujours de ligne `companies` : la présence est vraie
            // dès qu'UNE des trois sondes répond.
            'is_known'           => $row !== null || $isVendeur || $hasListing,
            'in_companies'       => $row !== null,
            'name'               => $row->name ?? null,
            'is_target'          => (bool) ($row->is_target ?? false),
            'is_vendeur'         => $isVendeur,
            'has_active_listing' => $hasListing,
        ];
    }
}
