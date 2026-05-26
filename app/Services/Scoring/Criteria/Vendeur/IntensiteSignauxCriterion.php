<?php

namespace App\Services\Scoring\Criteria\Vendeur;

class IntensiteSignauxCriterion implements VendeurCriterionInterface
{
    use IsBaseCriterion;

    public function getName(): string
    {
        return 'intensite_signaux';
    }

    public function evaluate(array $data): array
    {
        $nb = (int) ($data['nb_signaux'] ?? 0);

        if ($nb === 0) {
            return ['score' => 0, 'max' => 25, 'details' => 'Aucun signal BODACC détecté'];
        }

        if ($nb >= 5) {
            return ['score' => 25, 'max' => 25, 'details' => "{$nb} signaux BODACC — activité de modification intense (≥5)"];
        }

        if ($nb === 4) {
            return ['score' => 20, 'max' => 25, 'details' => "{$nb} signaux BODACC — forte activité de modification"];
        }

        if ($nb === 3) {
            return ['score' => 15, 'max' => 25, 'details' => "{$nb} signaux BODACC — activité de modification notable"];
        }

        if ($nb === 2) {
            return ['score' => 10, 'max' => 25, 'details' => "{$nb} signaux BODACC — activité de modification modérée"];
        }

        return ['score' => 5, 'max' => 25, 'details' => '1 signal BODACC — signal faible'];
    }
}
