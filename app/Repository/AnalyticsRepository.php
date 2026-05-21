<?php

namespace App\Repository;

use App\Models\BodaccAnnouncement;
use App\Models\Company;
use App\Models\OpportunityScore;
use App\Services\NafService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AnalyticsRepository
{
    public function __construct(protected NafService $nafService) {}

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

    public function getTimelineData(int $months = 6): Collection
    {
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
    public function getCompaniesMap(array $departments): array
    {
        return Company::query()
            ->whereHas('opportunityScore')
            ->with('opportunityScore:id,company_id,score,level')
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->where(function ($q) use ($departments) {
                foreach ($departments as $dept) {
                    $q->orWhere('postal_code', 'LIKE', substr((string) $dept, 0, 2) . '%');
                }
            })
            ->select('id', 'siren', 'name', 'city', 'postal_code', 'health_status', 'effectifs', 'latitude', 'longitude')
            ->limit(300)
            ->get()
            ->map(fn($c) => [
                'siren'         => $c->siren,
                'name'          => $c->name,
                'city'          => $c->city,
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
