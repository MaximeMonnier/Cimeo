<?php

namespace App\Services\Scoring\Criteria\Vendeur;

use App\Services\NafService;

class SecteurCessionCriterion implements VendeurCriterionInterface
{
    use IsBaseCriterion;

    // Familles avec forte activité de cession (basé sur les données CessionsRepository)
    private const HIGH_CESSION_FAMILLES = [
        'Commerce de détail',
        'Restauration & CHR',
        'Industrie manufacturière',
        'Commerce de gros',
        'Immobilier',
    ];

    private const MEDIUM_CESSION_FAMILLES = [
        'Services aux entreprises',
        'Transport & Logistique',
        'Construction & BTP',
        'Santé & Action sociale',
    ];

    public function __construct(
        protected NafService $nafService,
    ) {}

    public function getName(): string
    {
        return 'secteur_cession';
    }

    public function evaluate(array $data): array
    {
        $codeNaf = $data['code_naf'] ?? null;

        if (! $codeNaf) {
            return ['score' => 3, 'max' => 10, 'details' => 'Secteur NAF inconnu — score neutre'];
        }

        $famille = $this->nafService->famille($codeNaf);

        if (in_array($famille, self::HIGH_CESSION_FAMILLES, true)) {
            return ['score' => 10, 'max' => 10, 'details' => "Secteur {$famille} — forte activité de cession historique"];
        }

        if (in_array($famille, self::MEDIUM_CESSION_FAMILLES, true)) {
            return ['score' => 6, 'max' => 10, 'details' => "Secteur {$famille} — activité de cession modérée"];
        }

        $label = $this->nafService->shortLabel($codeNaf);

        return ['score' => 3, 'max' => 10, 'details' => "Secteur {$label} — faible activité de cession historique"];
    }
}
