<?php

namespace App\Services\Scoring\Criteria\Vendeur;

interface VendeurCriterionInterface
{
    public function getName(): string;

    /**
     * @param  array<string, mixed>  $data  Données agrégées depuis bodacc_scan + companies
     * @return array{score: int, max: int, details: string}
     */
    public function evaluate(array $data): array;
}
