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
        public ?string $postalCode = null,
        public ?string $city = null,
        public ?string $nafCode = null,
    ) {
    }

    public static function fromApi(array $data): self
    {
        $u = $data['uniteLegale'] ?? [];
        $periode = $u['periodesUniteLegale'][0] ?? [];
        $addressData = $periode['adresseEtablissement'] ?? [];
        $status = $u['statutDiffusionUniteLegale'] ?? null;
        $apeLabel = $periode['labelActivitePrincipaleUniteLegale'] ?? null;

        // Construire une string d'adresse lisible depuis les composants INSEE
        $addressParts = array_filter([
            trim(implode(' ', array_filter([
                $addressData['numeroVoieEtablissement'] ?? null,
                $addressData['typeVoieEtablissement'] ?? null,
                $addressData['libelleVoieEtablissement'] ?? null,
            ]))),
            $addressData['codePostalEtablissement'] ?? null,
            $addressData['libelleCommuneEtablissement'] ?? null,
        ]);
        $addressString = $addressParts ? implode(', ', $addressParts) : null;

        return new self(
            siren: $u['siren'] ?? '',
            name: $periode['denominationUniteLegale'] ?? $periode['nomUniteLegale'] ?? 'N/A',
            activity: $periode['nomenclatureActivitePrincipaleUniteLegale'] ?? null,
            effectifs: isset($u['trancheEffectifsUniteLegale']) ? (int) $u['trancheEffectifsUniteLegale'] : null,
            categorie: $u['categorieEntreprise'] ?? null,
            creationDate: $u['dateCreationUniteLegale'] ?? null,
            address: $addressString,
            status: $status,
            apeLabel: $apeLabel,
            postalCode: $addressData['codePostalEtablissement'] ?? null,
            city: $addressData['libelleCommuneEtablissement'] ?? null,
            nafCode: $periode['activitePrincipaleUniteLegale'] ?? null,
        );
    }
}
