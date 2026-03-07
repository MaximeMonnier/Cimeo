<?php

namespace App\Repository;

use App\DTO\Company\CompanyDto;
use App\Models\Company;
use App\Services\Company\CompanyQualifier;
use Illuminate\Database\Eloquent\Collection;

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
            ->with('opportunityScore')
            ->join('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
            ->orderByDesc('opportunity_scores.score')
            ->limit($limit)
            ->select('companies.*')
            ->get();
    }

    public function upsertFromDto(CompanyDto $dto): Company
    {
        // 1. Sauvegarde de l'entreprise
        $company = Company::updateOrCreate(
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
            ]
        );

        // 2. Sauvegarde des annonces BODACC avec qualification
        foreach ($dto->annonces as $annonce) {
            // Génération d'un external_id unique basé sur les données de l'annonce
            $externalId = md5($annonce->type . $annonce->date . $annonce->content);

            // Qualifier l'annonce
            $announcementQualification = $this->qualifier->qualifyAnnouncement(
                $annonce->type,
                $annonce->content,
                $annonce->typeLib,
                $annonce->familleLib
            );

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

        return $company->fresh(['bodaccAnnouncements']);
    }
}