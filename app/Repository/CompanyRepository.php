<?php

namespace App\Repository;

use App\DTO\Company\CompanyDto;
use App\Models\Company;
use App\Services\Company\CompanyQualifier;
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
        return Company::query()
            ->when($onlyScoredCompanies, fn($q) => $q->whereHas('opportunityScore'))
            ->whereNotNull('naf_code')
            ->select('naf_code', 'ape_label')
            ->distinct()
            ->orderBy('naf_code')
            ->get()
            ->map(fn($c) => [
                'value' => substr($c->naf_code, 0, 2),
                'label' => substr($c->naf_code, 0, 2) . ' - ' . ($c->ape_label
                    ? substr($c->ape_label, 0, 40)
                    : 'Secteur inconnu'),
            ])
            ->unique('value')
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