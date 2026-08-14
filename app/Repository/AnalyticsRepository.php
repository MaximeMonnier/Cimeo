<?php

namespace App\Repository;

use App\Models\BodaccAnnouncement;
use App\Models\Company;
use App\Models\OpportunityScore;
use App\Services\NafService;
use App\Support\CacheKeys;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AnalyticsRepository
{
    public function __construct(
        protected NafService $nafService,
        protected CompanyRepository $companyRepository,
    ) {}

    /**
     * Bloc agrégé de la page Analytics (hors timelineData, qui dépend du paramètre dynamique
     * timeline_months). Calcul + cache centralisés ici (PATTERNS.md §1/§6 : l'agrégation multi-JOIN
     * n'a plus sa place dans le controller).
     *
     * ⚡ OPT-R2 (OPTIMISATION.md §17) : réchauffé hors requête HTTP par `analytics:warm` (cron 30 min).
     * TTL CacheKeys::ANALYTICS_TTL (90 min ≥ 3× l'intervalle) → le cold path (~1,5 s, dominé par
     * getGeographicData ~850 ms) ne s'exécute jamais dans une requête utilisateur.
     */
    public function getAnalyticsIndexData(): array
    {
        return Cache::remember(CacheKeys::ANALYTICS_INDEX, CacheKeys::ANALYTICS_TTL, function () {
            $scoreDistribution      = $this->getScoreDistribution();
            $scoreRanges            = $this->getScoreRanges();
            $confidenceDistribution = $this->getConfidenceDistribution();
            $topSectors             = $this->getTopSectors();
            $topRegions             = $this->getTopRegions();
            $geographicData         = $this->getGeographicData();
            $topNafCodes            = $this->getTopNafCodes(30);

            $stats = [
                'total_companies'       => Company::where('is_target', true)->count(),
                'total_scored'          => OpportunityScore::count(),
                'excellent_count'       => $scoreDistribution['excellent'] ?? 0,
                'good_count'            => $scoreDistribution['good'] ?? 0,
                'medium_count'          => $scoreDistribution['medium'] ?? 0,
                'low_count'             => $scoreDistribution['low'] ?? 0,
                'avg_score'             => round(OpportunityScore::avg('score'), 1),
                'high_confidence_count' => $confidenceDistribution['high'] ?? 0,
            ];

            return [
                'stats'                  => $stats,
                'scoreDistribution'      => $scoreDistribution,
                'scoreRanges'            => $scoreRanges,
                'topOpportunities'       => [],  // injecté hors cache par le controller (donnée per-user)
                'confidenceDistribution' => $confidenceDistribution,
                'topSectors'             => $topSectors,
                'topRegions'             => $topRegions,
                'geographicData'         => $geographicData,
                'topNafCodes'            => $topNafCodes,
            ];
        });
    }

    /**
     * Top 10 opportunités pour la page Analytics (sans is_favorite — injecté par le controller).
     * ⚡ OPT-R2 : caché + réchauffé par `analytics:warm`.
     */
    public function getTopOpportunitiesData(): array
    {
        return Cache::remember(CacheKeys::ANALYTICS_TOP_OPPORTUNITIES, CacheKeys::ANALYTICS_TTL, function () {
            return $this->companyRepository->getTopOpportunities(10)
                ->map(fn($company) => [
                    'id'               => $company->id,
                    'siren'            => $company->siren,
                    'name'             => $company->name,
                    'city'             => $company->city,
                    'score'            => $company->opportunityScore?->score,
                    'level'            => $company->opportunityScore?->level,
                    'level_label'      => $company->opportunityScore?->level_label,
                    'confidence'       => $company->opportunityScore?->confidence,
                    'confidence_label' => $company->opportunityScore?->confidence_label,
                    'naf_code'         => $company->naf_code,
                    'ape_label'        => $company->ape_label,
                    'effectifs'        => $company->effectifs,
                ])
                ->values()
                ->all();
        });
    }

    public function getScoreDistribution(): Collection
    {
        return OpportunityScore::query()
            ->select('level', DB::raw('count(*) as count'))
            ->groupBy('level')
            ->get()
            ->mapWithKeys(fn($item) => [$item->level => $item->count]);
    }

    public function getScoreRanges(): array
    {
        $raw = DB::table('opportunity_scores')
            ->selectRaw("
                SUM(CASE WHEN score BETWEEN 90 AND 100 THEN 1 ELSE 0 END) as `90-100`,
                SUM(CASE WHEN score BETWEEN 80 AND 89  THEN 1 ELSE 0 END) as `80-89`,
                SUM(CASE WHEN score BETWEEN 70 AND 79  THEN 1 ELSE 0 END) as `70-79`,
                SUM(CASE WHEN score BETWEEN 60 AND 69  THEN 1 ELSE 0 END) as `60-69`,
                SUM(CASE WHEN score BETWEEN 50 AND 59  THEN 1 ELSE 0 END) as `50-59`,
                SUM(CASE WHEN score BETWEEN 40 AND 49  THEN 1 ELSE 0 END) as `40-49`,
                SUM(CASE WHEN score < 40              THEN 1 ELSE 0 END) as `0-39`
            ")
            ->first();

        return [
            '90-100' => (int) $raw->{'90-100'},
            '80-89'  => (int) $raw->{'80-89'},
            '70-79'  => (int) $raw->{'70-79'},
            '60-69'  => (int) $raw->{'60-69'},
            '50-59'  => (int) $raw->{'50-59'},
            '40-49'  => (int) $raw->{'40-49'},
            '0-39'   => (int) $raw->{'0-39'},
        ];
    }

    public function getConfidenceDistribution(): Collection
    {
        return OpportunityScore::query()
            ->select('confidence', DB::raw('count(*) as count'))
            ->groupBy('confidence')
            ->get()
            ->mapWithKeys(fn($item) => [$item->confidence => $item->count]);
    }

    public function getTopSectors(): Collection
    {
        return DB::table('companies')
            ->join('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
            ->whereNull('companies.deleted_at')
            ->where('opportunity_scores.score', '>=', 60)
            ->whereNotNull('companies.naf_code')
            ->selectRaw('SUBSTRING(companies.naf_code, 1, 2) as sector, COUNT(*) as count, ROUND(AVG(opportunity_scores.score)) as avg_score')
            ->groupBy('sector')
            ->orderByDesc('count')
            ->limit(10)
            ->get()
            ->mapWithKeys(fn($item) => [$item->sector => [
                'count'     => $item->count,
                'avg_score' => $item->avg_score,
                'label'     => config("naf.divisions.{$item->sector}", "NAF {$item->sector}"),
            ]]);
    }

    public function getTopRegions(): Collection
    {
        return DB::table('companies')
            ->join('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
            ->whereNull('companies.deleted_at')
            ->where('opportunity_scores.score', '>=', 60)
            ->whereNotNull('companies.postal_code')
            ->selectRaw('SUBSTRING(companies.postal_code, 1, 2) as department, COUNT(*) as count, ROUND(AVG(opportunity_scores.score)) as avg_score')
            ->groupBy('department')
            ->orderByDesc('count')
            ->limit(10)
            ->get()
            ->mapWithKeys(fn($item) => [$item->department => [
                'count'      => $item->count,
                'avg_score'  => $item->avg_score,
                'department' => $item->department,
            ]]);
    }

    public function getGeographicData(): Collection
    {
        return DB::table('companies')
            ->join('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
            ->whereNull('companies.deleted_at')
            ->whereNotNull('companies.postal_code')
            ->selectRaw('
                SUBSTRING(companies.postal_code, 1, 2) as department,
                COUNT(*) as count,
                SUM(CASE WHEN opportunity_scores.level = "excellent" THEN 1 ELSE 0 END) as excellent,
                SUM(CASE WHEN opportunity_scores.level = "good" THEN 1 ELSE 0 END) as good,
                ROUND(AVG(opportunity_scores.score), 1) as avg_score
            ')
            ->groupBy('department')
            ->get()
            ->map(fn($item) => [
                'department' => $item->department,
                'count'      => $item->count,
                'excellent'  => $item->excellent,
                'good'       => $item->good,
                'avg_score'  => $item->avg_score,
            ])
            ->values();
    }

    /**
     * Carte d'accueil — reprises agrégées par (département × famille NAF).
     *
     * Alimente la couche "Reprises" de la carte d'accueil (`/`). "Reprises" = TOUTES les entreprises
     * en procédure judiciaire (`is_target = true`), scorées OU NON — la carte donne la vision
     * GÉNÉRALE (géographie + volume) des reprises, pas un classement (le scoring/la valorisation =
     * page de détail du Module Reprise). Avant juin 2026 : seules les scorées (JOIN opportunity_scores)
     * apparaissaient → ~1/3 des reprises (les plus récentes, pas encore scorées) étaient invisibles.
     * Cohérent avec le tableau (CompanyRepository::getPaginatedOpportunities + `include_unscored`).
     *
     * Groupé par famille pour permettre le filtrage secteur 100 % côté client (la vue par défaut
     * somme les familles par département). La famille est dérivée du code NAF via
     * NafService::buildFamilleSQL — MÊME expression que celle figeant `vendeur_potentiels.famille`
     * au rebuild → les libellés sont identiques entre couches (filtre secteur cohérent).
     *
     * Garde DOM-TOM : départements 97x/98x sur 3 caractères, cohérent avec `departement_carte`
     * du Module Vendeur (cf. piège documenté dans app/Models/CLAUDE.md).
     *
     * ⚡ Caché (CacheKeys::CARTE_OPPORTUNITES, TTL CARTE_TTL = 90 min), réchauffé par `carte:warm`.
     * Filtre `is_target` indexé + agrégation directe sur `companies` (plus de JOIN) → cold ~léger.
     *
     * @return Collection<int, array{department: string, famille: string, count: int}>
     */
    public function getCarteOpportunites(): Collection
    {
        return Cache::remember(CacheKeys::CARTE_OPPORTUNITES, CacheKeys::CARTE_TTL, function () {
            $familleSql = $this->nafService->buildFamilleSQL('companies.naf_code', withDot: true);
            $deptSql = "CASE WHEN SUBSTR(companies.postal_code, 1, 2) IN ('97', '98')
                             THEN SUBSTR(companies.postal_code, 1, 3)
                             ELSE SUBSTR(companies.postal_code, 1, 2) END";

            // Compteurs par tranche de fraîcheur (filtre période côté front, 0 requête en plus) —
            // SUM(procedure_date >= cutoff). Cutoffs relatifs au moment du calcul, rafraîchis toutes
            // les 30 min par carte:warm (drift négligeable). NULL procedure_date → exclu des tranches.
            [$d7, $d30, $d90, $d365] = \App\Support\Freshness::cutoffs();

            return DB::table('companies')
                ->whereNull('companies.deleted_at')
                ->where('companies.is_target', true)
                ->whereNotNull('companies.postal_code')
                ->where('companies.postal_code', '!=', '')
                ->selectRaw("{$deptSql} AS department, {$familleSql} AS famille, COUNT(*) AS count,
                    SUM(companies.procedure_date >= ?) AS count_7d,
                    SUM(companies.procedure_date >= ?) AS count_30d,
                    SUM(companies.procedure_date >= ?) AS count_90d,
                    SUM(companies.procedure_date >= ?) AS count_365d", [$d7, $d30, $d90, $d365])
                ->groupBy('department', 'famille')
                ->get()
                ->map(fn ($r) => [
                    'department' => (string) $r->department,
                    'famille'    => (string) $r->famille,
                    'count'      => (int) $r->count,
                    'count_7d'   => (int) $r->count_7d,
                    'count_30d'  => (int) $r->count_30d,
                    'count_90d'  => (int) $r->count_90d,
                    'count_365d' => (int) $r->count_365d,
                ])
                ->values();
        });
    }

    /**
     * Date d'entrée en procédure la plus récente parmi les reprises — « jusqu'où va » la couche
     * Reprises de la carte d'accueil.
     *
     * Affichée sous le filtre « Fraîcheur » : les trois couches n'avancent pas au même rythme (les
     * annonces sont scrapées chaque jour, les reprises dépendent du scan BODACC), si bien qu'un
     * « 30 derniers jours » peut ne renvoyer aucune reprise sans que rien ne soit cassé. Sans cette
     * date, l'utilisateur ne peut pas distinguer « aucune reprise récente » de « données en retard ».
     *
     * ~30 ms (pas d'index sur `procedure_date`, filtre `is_target` sur 374k lignes) — sorti de la
     * requête HTTP par le cache, réchauffé par `carte:warm` comme les deux couches d'agrégats.
     */
    public function getCarteOpportunitesMaxDate(): ?string
    {
        return Cache::remember(CacheKeys::CARTE_FRESHNESS_REPRISES, CacheKeys::CARTE_TTL, function () {
            $max = DB::table('companies')
                ->where('is_target', true)
                ->whereNull('deleted_at')
                ->max('procedure_date');

            return $max ? Carbon::parse($max)->format('Y-m-d') : null;
        });
    }

    /**
     * Évolution mensuelle des annonces BODACC sur N mois (6/12/24 — paramètre dynamique).
     *
     * ⚡ OPT-R2 (OPTIMISATION.md §17) : cachée par valeur de `months` (les 3 vues 6/12/24 sont
     * préchauffées par `analytics:warm`, comme OPT-V2 le fait pour getSignauxMensuel). Le scan
     * `date >= …` bénéficie de l'index `bodacc_announcements_date_index` (range scan index-only)
     * → ~47 ms (6 mois) / ~96 ms (24 mois) au remplissage du cache (était ~780–880 ms full scan).
     */
    public function getTimelineData(int $months = 6): Collection
    {
        return Cache::remember(CacheKeys::ANALYTICS_TIMELINE_PREFIX . $months, CacheKeys::ANALYTICS_TTL, function () use ($months) {
            return BodaccAnnouncement::query()
                ->where('date', '>=', Carbon::now()->subMonths($months))
                ->whereNotNull('date')
                ->select(
                    DB::raw('DATE_FORMAT(date, "%Y-%m") as month'),
                    DB::raw('count(*) as count')
                )
                ->groupBy('month')
                ->orderBy('month')
                ->get()
                ->map(fn($item) => [
                    'month' => Carbon::createFromFormat('Y-m', $item->month)->format('M Y'),
                    'count' => $item->count,
                ]);
        });
    }

    /**
     * Top codes NAF détaillés pour les entreprises-cibles scorées.
     *
     * Retourne pour chaque code NAF : volume, % du total, score moyen,
     * nb d'opportunités "excellent" et "good", famille M&A.
     */
    public function getTopNafCodes(int $limit = 30): Collection
    {
        return Cache::remember('analytics.top_naf_codes.v1', 3600, function () use ($limit) {
            $rows = DB::table('companies')
                ->join('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
                ->whereNull('companies.deleted_at')
                ->where('companies.is_target', true)
                ->whereNotNull('companies.naf_code')
                ->where('companies.naf_code', '!=', '')
                ->selectRaw('
                    companies.naf_code AS code,
                    COUNT(*) AS cnt,
                    ROUND(AVG(opportunity_scores.score), 1) AS avg_score,
                    SUM(CASE WHEN opportunity_scores.level = "excellent" THEN 1 ELSE 0 END) AS excellent_cnt,
                    SUM(CASE WHEN opportunity_scores.level = "good"      THEN 1 ELSE 0 END) AS good_cnt
                ')
                ->groupBy('companies.naf_code')
                ->orderByDesc('cnt')
                ->limit($limit)
                ->get();

            $total = $rows->sum('cnt');

            return $rows->map(fn($r) => [
                'code'          => $r->code,
                'label'         => $this->nafService->getLibelle($r->code),
                'famille'       => $this->nafService->famille($r->code),
                'count'         => (int) $r->cnt,
                'pct'           => $total > 0 ? round($r->cnt / $total * 100, 1) : 0.0,
                'avg_score'     => (float) $r->avg_score,
                'excellent_cnt' => (int) $r->excellent_cnt,
                'good_cnt'      => (int) $r->good_cnt,
            ])->values();
        });
    }

    /**
     * Entreprises géocodées pour la carte interactive (filtrées par département).
     *
     * @param array $departments Préfixes de départements (ex: ['75', '92'])
     */
    public function getCompaniesMap(array $departments, bool $includeUnscored = false, ?array $bounds = null): array
    {
        $query = Company::query()
            ->with('opportunityScore:id,company_id,score,level')
            ->whereNotNull('companies.latitude')
            ->whereNotNull('companies.longitude')
            ->where(function ($q) use ($departments) {
                foreach ($departments as $dept) {
                    $q->orWhere('companies.postal_code', 'LIKE', substr((string) $dept, 0, 2) . '%');
                }
            })
            ->select('companies.id', 'companies.siren', 'companies.name', 'companies.city', 'companies.postal_code', 'companies.health_status', 'companies.effectifs', 'companies.latitude', 'companies.longitude')
            // Plafond élargi quand on filtre par cadre visible (couverture locale complète au zoom).
            ->limit($bounds ? 1000 : 300);

        // Restreint au cadre réellement visible (zoom ≥ 8) → le plafond ne tronque plus les points en vue
        // (sans bounds, le filtre « département + padding » sature le plafond et évince des points locaux).
        if ($bounds !== null) {
            $query->whereBetween('companies.latitude', [$bounds['south'], $bounds['north']])
                ->whereBetween('companies.longitude', [$bounds['west'], $bounds['east']]);
        }

        if ($includeUnscored) {
            // Carte d'accueil — couche Reprises exhaustive : TOUTES les reprises géocodées (is_target,
            // scorées ou non), scorées d'abord (score décroissant) pour que le plafond de 300 privilégie
            // les meilleures opportunités. Cohérent avec getCarteOpportunites() (where is_target=true).
            $query->where('companies.is_target', true)
                ->leftJoin('opportunity_scores', 'opportunity_scores.company_id', '=', 'companies.id')
                ->orderByRaw('opportunity_scores.score IS NULL')
                ->orderByDesc('opportunity_scores.score');
        } else {
            // Page Analytics — comportement par défaut : reprises scorées uniquement.
            $query->whereHas('opportunityScore');
        }

        return $query->get()
            ->map(fn($c) => [
                'siren'         => $c->siren,
                'name'          => $c->name,
                'city'          => $c->city,
                // Repli de localisation côté carte quand `city` est absente (nom du département).
                'postal_code'   => $c->postal_code,
                'health_status' => $c->health_status,
                'effectifs'     => $c->effectifs,
                'score'         => $c->opportunityScore?->score,
                'level'         => $c->opportunityScore?->level,
                'latitude'      => (float) $c->latitude,
                'longitude'     => (float) $c->longitude,
            ])
            ->values()
            ->all();
    }
}
