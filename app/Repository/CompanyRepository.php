<?php

namespace App\Repository;

use App\DTO\Company\CompanyDto;
use App\Models\Company;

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
                'category' => $dto->category,
                'effectifs' => $dto->effectifs,
                'creation_date' => $dto->creationDate,
                'address' => $dto->address,
                'status' => $dto->status,
                'ape_label' => $dto->apeLabel,
            ]
        );

        // 2. Sauvegarde des annonces BODACC
        foreach ($dto->annonces as $annonce) {
            // Génération d'un external_id unique basé sur les données de l'annonce
            $externalId = md5($annonce->type . $annonce->date . $annonce->content);

            $company->annonces()->updateOrCreate(
                ['external_id' => $externalId],
                [
                    'title' => $annonce->type,
                    'content' => $annonce->content,
                    'date' => $annonce->date,
                ]
            );
        }

        return $company;
    }
}