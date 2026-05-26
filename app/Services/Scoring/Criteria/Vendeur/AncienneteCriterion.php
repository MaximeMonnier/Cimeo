<?php

namespace App\Services\Scoring\Criteria\Vendeur;

class AncienneteCriterion implements VendeurCriterionInterface
{
    use IsBaseCriterion;

    public function getName(): string
    {
        return 'anciennete';
    }

    public function evaluate(array $data): array
    {
        $dateCreation = $data['date_creation_entreprise'] ?? null;

        if (! $dateCreation) {
            return ['score' => 5, 'max' => 15, 'details' => 'Ancienneté inconnue — score neutre'];
        }

        try {
            $creation = new \DateTime($dateCreation);
            $now      = new \DateTime();
            $age      = (int) $now->diff($creation)->y;
        } catch (\Throwable) {
            return ['score' => 5, 'max' => 15, 'details' => 'Date de création invalide — score neutre'];
        }

        // Entreprises matures = plus susceptibles d'être cédées
        if ($age >= 20) {
            return ['score' => 15, 'max' => 15, 'details' => "Entreprise créée depuis {$age} ans — très mature, cession probable"];
        }

        if ($age >= 15) {
            return ['score' => 12, 'max' => 15, 'details' => "Entreprise créée depuis {$age} ans — mature"];
        }

        if ($age >= 10) {
            return ['score' => 10, 'max' => 15, 'details' => "Entreprise créée depuis {$age} ans — établie"];
        }

        if ($age >= 5) {
            return ['score' => 7, 'max' => 15, 'details' => "Entreprise créée depuis {$age} ans — en développement"];
        }

        if ($age >= 2) {
            return ['score' => 4, 'max' => 15, 'details' => "Entreprise créée depuis {$age} ans — jeune"];
        }

        return ['score' => 2, 'max' => 15, 'details' => "Entreprise créée depuis {$age} an(s) — très récente, cession peu probable"];
    }
}
