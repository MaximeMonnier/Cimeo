<?php

namespace App\Services\Scoring\Criteria\Vendeur;

class AgeDirigeantCriterion implements VendeurCriterionInterface
{
    use IsBaseCriterion;

    public function getName(): string
    {
        return 'age_dirigeant';
    }

    public function evaluate(array $data): array
    {
        $dateNaissance = $data['date_naissance_dirigeant'] ?? null;

        if (! $dateNaissance || ! preg_match('/^\d{4}-\d{2}$/', $dateNaissance)) {
            return ['score' => 0, 'max' => 30, 'details' => 'Âge dirigeant inconnu'];
        }

        [$year, $month] = explode('-', $dateNaissance);
        $age = (int) date('Y') - (int) $year;
        if ((int) date('m') < (int) $month) {
            $age--;
        }

        if ($age < 18 || $age > 110) {
            return ['score' => 0, 'max' => 30, 'details' => 'Âge dirigeant invalide'];
        }

        // Zone de cession maximale : 60–70 ans
        if ($age >= 60 && $age <= 70) {
            return ['score' => 30, 'max' => 30, 'details' => "Dirigeant à {$age} ans — zone de cession optimale (60-70 ans)"];
        }

        if ($age > 70 && $age <= 78) {
            return ['score' => 25, 'max' => 30, 'details' => "Dirigeant à {$age} ans — transmission probable à court terme"];
        }

        if ($age > 78) {
            return ['score' => 20, 'max' => 30, 'details' => "Dirigeant à {$age} ans — risque de transmission urgente"];
        }

        if ($age >= 55 && $age < 60) {
            return ['score' => 20, 'max' => 30, 'details' => "Dirigeant à {$age} ans — approche zone de cession (55-60 ans)"];
        }

        if ($age >= 50 && $age < 55) {
            return ['score' => 10, 'max' => 30, 'details' => "Dirigeant à {$age} ans — horizon de cession à moyen terme"];
        }

        if ($age >= 40 && $age < 50) {
            return ['score' => 5, 'max' => 30, 'details' => "Dirigeant à {$age} ans — cession peu probable à court terme"];
        }

        return ['score' => 2, 'max' => 30, 'details' => "Dirigeant à {$age} ans — cession très peu probable"];
    }
}
