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
        public array $annonces = [],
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
            annonces: $bodacc->announcements
        );
    }
}
