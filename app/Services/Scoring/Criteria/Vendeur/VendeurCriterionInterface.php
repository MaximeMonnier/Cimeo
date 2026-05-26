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

    /**
     * Indique si ce critère est un bonus (hors dénominateur de normalisation).
     *
     * Les critères bonus ajoutent leurs points directement au score normalisé des
     * critères de base, sans gonfler le dénominateur — ce qui évite de pénaliser
     * les entreprises qui ne déclenchent pas le bonus.
     *
     * Par défaut : false (critère de base, compris dans la normalisation).
     */
    public function isBonus(): bool;
}
