<?php

namespace App\Services\Scoring\Criteria;

use App\Models\Company;

class SectorCriterion implements CriterionInterface
{
    /**
     * Scores par secteur NAF (section 2 premiers chiffres)
     */
    protected const SECTOR_SCORES = [
        // Tech & Digital
        '62' => 30, // Programmation informatique, conseil
        '63' => 30, // Services d'information
        '58' => 28, // Édition (dont édition de logiciels)

        // Services B2B attractifs
        '70' => 25, // Conseil de gestion
        '71' => 25, // Architecture, ingénierie
        '69' => 25, // Activités juridiques et comptables
        '73' => 23, // Publicité et études de marché
        '74' => 22, // Autres activités spécialisées

        // Commerce
        '46' => 20, // Commerce de gros
        '47' => 18, // Commerce de détail
        '45' => 20, // Commerce et réparation automobile

        // Industrie
        '25' => 20, // Fabrication de produits métalliques
        '28' => 22, // Fabrication de machines
        '27' => 21, // Fabrication d'équipements électriques

        // Services moins attractifs
        '56' => 12, // Restauration
        '55' => 15, // Hébergement
        '49' => 18, // Transports terrestres
    ];

    public function getName(): string
    {
        return 'Attractivité du secteur';
    }

    public function evaluate(Company $company): array
    {
        if (empty($company->naf_code)) {
            return [
                'score' => 15,
                'max' => 30,
                'details' => 'Secteur non renseigné',
            ];
        }

        $nafSection = substr($company->naf_code, 0, 2);
        $score = self::SECTOR_SCORES[$nafSection] ?? 15; // Score par défaut moyen

        $sectorName = $this->getSectorName($nafSection);

        return [
            'score' => $score,
            'max' => 30,
            'details' => "Secteur {$sectorName} (NAF {$nafSection})",
        ];
    }

    protected function getSectorName(string $nafSection): string
    {
        $names = [
            '62' => 'Tech/Informatique',
            '63' => 'Services information',
            '58' => 'Édition/Logiciels',
            '70' => 'Conseil gestion',
            '71' => 'Ingénierie',
            '69' => 'Juridique/Comptable',
            '73' => 'Publicité',
            '74' => 'Services spécialisés',
            '46' => 'Commerce gros',
            '47' => 'Commerce détail',
            '45' => 'Auto/Moto',
            '25' => 'Métallurgie',
            '28' => 'Machines',
            '27' => 'Électrique',
            '56' => 'Restauration',
            '55' => 'Hébergement',
            '49' => 'Transport',
        ];

        return $names[$nafSection] ?? 'Autre secteur';
    }
}
