<?php

namespace App\Repositories;

use App\DTO\Company\CompanyDto;
use App\Models\Company;
use App\Models\BodaccAnnouncement;

class CompanyRepository
{
    public function upsertFromDto(CompanyDto $dto): Company
    {
        // 1. Sauvegarde de l'entreprise
        $company = Company::updateOrCreate(
            ['siren' => $dto->siren],
            [
                'name' => $dto->name,
                'activity' => $dto->activity,
                'categorie' => $dto->category,
                'effectifs' => $dto->effectifs,
                'creation_date' => $dto->creationDate,
                'address' => $dto->address,
                'status' => $dto->status,
                'ape_label' => $dto->apeLabel,
            ]
        );

        // 2. Sauvegarde des annonces BODACC
        foreach ($dto->annonces as $a) {
            $company->annonces()->updateOrCreate(
                ['external_id' => $a['id'] ?? null],
                [
                    'title' => $a['title'] ?? null,
                    'content' => $a['content'] ?? null,
                    'date' => $a['date'] ?? null,
                ]
            );
        }

        return $company;
    }
}