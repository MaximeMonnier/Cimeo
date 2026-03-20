<?php

namespace App\Services\Scoring\Criteria;

use App\Models\Company;
use App\Services\NafService;

class SectorCriterion implements CriterionInterface
{
    public function __construct(
        protected NafService $nafService
    ) {}

    public function getName(): string
    {
        return 'Attractivité du secteur';
    }

    public function evaluate(Company $company): array
    {
        if (empty($company->naf_code)) {
            return [
                'score'   => 15,
                'max'     => 30,
                'details' => 'Secteur non renseigné',
            ];
        }

        $score     = $this->nafService->scoreValue($company->naf_code);
        $div       = $this->nafService->divisionCode($company->naf_code);
        $label     = $this->nafService->shortLabel($company->naf_code);

        return [
            'score'   => $score,
            'max'     => 30,
            'details' => "{$label} (NAF {$div})",
        ];
    }
}
