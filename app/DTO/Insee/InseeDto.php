<?php

namespace App\DTO\Insee;

class InseeDto
{
    public function __construct(
        public string $siren,
        public string $name,
        public ?string $activity,
        public ?int $effectifs,
        public ?string $categorie,
        public ?string $creationDate,
    ) {
    }

    public static function fromApi(array $data): self
    {
        $u = $data['uniteLegale'] ?? [];
        $periode = $u['periodesUniteLegale'][0] ?? []; // période la plus récente

        return new self(
            siren: $u['siren'] ?? '',
            name: $periode['denominationUniteLegale'] ?? $periode['nomUniteLegale'] ?? 'N/A',
            activity: $periode['nomenclatureActivitePrincipaleUniteLegale'] ?? null,
            effectifs: isset($u['trancheEffectifsUniteLegale']) ? (int) $u['trancheEffectifsUniteLegale'] : null,
            categorie: $u['categorieEntreprise'] ?? null,
            creationDate: $u['dateCreationUniteLegale'] ?? null,
        );
    }
}
