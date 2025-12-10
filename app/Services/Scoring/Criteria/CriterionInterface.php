<?php

namespace App\Services\Scoring\Criteria;

use App\Models\Company;

interface CriterionInterface
{
    /**
     * Retourne le nom du critère
     */
    public function getName(): string;

    /**
     * Évalue une entreprise selon ce critère
     *
     * @return array{score: int, max: int, details: string}
     */
    public function evaluate(Company $company): array;
}
