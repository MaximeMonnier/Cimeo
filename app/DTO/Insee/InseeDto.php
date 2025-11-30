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
        public ?string $address,
        public ?string $status,
        public ?string $apeLabel,
    ) {
    }

    public static function fromApi(array $data): self
    {
        $u = $data['uniteLegale'] ?? [];
        $periode = $u['periodesUniteLegale'][0] ?? [];
        $address = $periode['adresseEtablissement'] ?? null;
        $status = $u['statutDiffusionUniteLegale'] ?? null;
        $apeLabel = $periode['labelActivitePrincipaleUniteLegale'] ?? null;

        return new self(
            siren: $u['siren'] ?? '',
            name: $periode['denominationUniteLegale'] ?? $periode['nomUniteLegale'] ?? 'N/A',
            activity: $periode['nomenclatureActivitePrincipaleUniteLegale'] ?? null,
            effectifs: isset($u['trancheEffectifsUniteLegale']) ? (int) $u['trancheEffectifsUniteLegale'] : null,
            categorie: $u['categorieEntreprise'] ?? null,
            creationDate: $u['dateCreationUniteLegale'] ?? null,
            address: $address,
            status: $status,
            apeLabel: $apeLabel,
        );
    }
}
