<?php

namespace App\Repository;

use App\DTO\Company\CompanyDto;
use App\Models\Company;
use App\Models\Favorite;
use App\Services\Company\CompanyQualifier;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class CompanyRepository
{
    public function __construct(
        protected CompanyQualifier $qualifier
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

    public function getDistinctSectors(bool $onlyScoredCompanies = false): \Illuminate\Support\Collection
    {
        $nafDivisions = config('naf.divisions', []);

        return Company::query()
            ->when($onlyScoredCompanies, fn($q) => $q->whereHas('opportunityScore'))
            ->whereNotNull('naf_code')
            ->selectRaw('SUBSTRING(naf_code, 1, 2) as division')
            ->distinct()
            ->orderBy('division')
            ->get()
            ->map(fn($c) => [
                'value' => $c->division,
                'label' => $c->division . ' - ' . ($nafDivisions[$c->division] ?? 'Secteur ' . $c->division),
            ])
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

    // ─── Liste générale d'entreprises ────────────────────────────────────────

    /**
     * Liste paginée de toutes les entreprises (vue "Toutes les entreprises").
     * Filtres supportés : search, health_status, is_target, sectors[], departments[],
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

        if (!empty($filters['sectors'])) {
            $sectors = (array) $filters['sectors'];
            $query->where(function ($q) use ($sectors) {
                foreach ($sectors as $sector) {
                    $q->orWhere('naf_code', 'LIKE', $sector . '%');
                }
            });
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

    // ─── Opportunités ─────────────────────────────────────────────────────────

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
            ->whereHas('opportunityScore')
            ->with(['opportunityScore', 'valuation'])
            ->withCount('financialData');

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

        if (!empty($filters['sectors'])) {
            $sectors = (array) $filters['sectors'];
            $query->where(function ($q) use ($sectors) {
                foreach ($sectors as $sector) {
                    $q->orWhere('naf_code', 'LIKE', $sector . '%');
                }
            });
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

        return $query;
    }

    /**
     * Liste paginée des opportunités avec tri.
     */
    public function getPaginatedOpportunities(array $filters, string $sortBy = 'score', string $sortOrder = 'desc', int $perPage = 20): LengthAwarePaginator
    {
        $query = $this->buildOpportunityQuery($filters);

        match ($sortBy) {
            'score'      => $query->join('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
                                   ->orderBy('opportunity_scores.score', $sortOrder)
                                   ->select('companies.*'),
            'valuation'  => $query->leftJoin('company_valuations', 'companies.id', '=', 'company_valuations.company_id')
                                   ->orderBy('company_valuations.valuation_median', $sortOrder)
                                   ->select('companies.*'),
            default      => $query->orderBy($sortBy, $sortOrder),
        };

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

    // ─── Pipeline BODACC ──────────────────────────────────────────────────────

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
}
