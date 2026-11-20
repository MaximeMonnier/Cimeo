<?php

namespace App\DTO\Company;

use App\DTO\Insee\InseeDto;

class CompanyDto
{
    public function __construct(
        public string $siren,
        public string $name,
        public ?string $activity,
        public ?string $category,
        public int $effectifs,
        public ?string $creationDate,
        public ?string $address,
        public ?string $status,
        public ?string $apeLabel,
        public ?string $postalCode = null,
        public ?string $city = null,
        public ?string $nafCode = null,
    ) {}

    public static function from(InseeDto $insee): self
    {
        return new self(
            siren: $insee->siren,
            name: $insee->name,
            activity: $insee->activity,
            category: $insee->categorie,
            effectifs: $insee->effectifs ?? 0,
            creationDate: $insee->creationDate,
            address: $insee->address,
            status: $insee->status,
            apeLabel: $insee->apeLabel,
            postalCode: $insee->postalCode,
            city: $insee->city,
            nafCode: $insee->nafCode,
        );
    }
}
