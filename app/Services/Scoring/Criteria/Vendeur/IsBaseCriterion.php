<?php

namespace App\Services\Scoring\Criteria\Vendeur;

/**
 * Trait pour les critères de base du VendeurScorer (non-bonus).
 * Implémente `isBonus(): false` — inclus dans la normalisation.
 */
trait IsBaseCriterion
{
    public function isBonus(): bool
    {
        return false;
    }
}
