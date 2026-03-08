<?php

namespace App\DTO\Company;

use App\DTO\Insee\InseeDto;
use App\DTO\Bodacc\BodaccDto;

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
        public array $annonces = [],
        public ?BodaccDto $bodaccData = null,
        public ?string $postalCode = null,
        public ?string $city = null,
        public ?string $nafCode = null,
    ) {
    }

    public static function from(InseeDto $insee, BodaccDto $bodacc): self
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
            annonces: $bodacc->announcements,
            bodaccData: $bodacc,
            postalCode: $insee->postalCode,
            city: $insee->city,
            nafCode: $insee->nafCode,
        );
    }
}
