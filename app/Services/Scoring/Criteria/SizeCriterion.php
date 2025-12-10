<?php

namespace App\Services\Scoring\Criteria;

use App\Models\Company;

class SizeCriterion implements CriterionInterface
{
    public function getName(): string
    {
        return 'Taille de l\'entreprise';
    }

    public function evaluate(Company $company): array
    {
        $effectifs = $company->effectifs ?? 0;

        // Sweet spot : 10-50 employés (idéal pour reprise)
        [$score, $comment] = match (true) {
            $effectifs === 0 => [5, 'Aucun employé'],
            $effectifs >= 1 && $effectifs <= 5 => [12, 'TPE (1-5 employés)'],
            $effectifs >= 6 && $effectifs <= 9 => [16, 'Petite équipe (6-9)'],
            $effectifs >= 10 && $effectifs <= 20 => [20, 'Sweet spot (10-20) ⭐'],
            $effectifs >= 21 && $effectifs <= 50 => [19, 'PME (21-50)'],
            $effectifs >= 51 && $effectifs <= 100 => [15, 'Moyenne entreprise (51-100)'],
            $effectifs >= 101 && $effectifs <= 250 => [12, 'Grande PME (101-250)'],
            $effectifs > 250 => [8, 'Trop grande (250+)'],
            default => [10, 'Effectifs inconnus'],
        };

        return [
            'score' => $score,
            'max' => 20,
            'details' => "{$effectifs} employés - {$comment}",
        ];
    }
}
