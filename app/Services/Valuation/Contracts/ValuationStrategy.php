<?php

namespace App\Services\Valuation\Contracts;

use App\Models\Company;
use App\Services\Valuation\DTOs\MethodResult;

/**
 * Interface pour les stratégies de valorisation
 */
interface ValuationStrategy
{
    /**
     * Détermine si cette méthode est applicable à l'entreprise
     */
    public function isApplicable(Company $company): bool;

    /**
     * Calcule la valorisation selon cette méthode
     */
    public function calculate(Company $company): MethodResult;

    /**
     * Retourne le nom de la méthode
     */
    public function getName(): string;
}
