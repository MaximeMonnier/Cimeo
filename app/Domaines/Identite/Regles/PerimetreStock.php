<?php

namespace App\Domaines\Identite\Regles;

/**
 * Périmètre du stock des entreprises actives (ADR-013) : unités actives des catégories
 * juridiques `1…` (entrepreneurs individuels), `5…` (sociétés commerciales) et `6…` (sociétés
 * civiles), diffusibles ou partiellement diffusibles ; les non diffusibles en sont absentes,
 * l'INSEE en interdisant la rediffusion.
 */
final class PerimetreStock
{
    private const ETAT_ACTIF = 'A';

    /** Premier caractère des catégories juridiques gardées. */
    private const CATEGORIES_GARDEES = ['1', '5', '6'];

    private const DIFFUSIONS_GARDEES = ['O', 'P'];

    public static function garde(?string $etat, ?string $diffusion, ?string $categorie): bool
    {
        return $etat === self::ETAT_ACTIF
            && in_array($diffusion, self::DIFFUSIONS_GARDEES, true)
            && in_array(substr((string) $categorie, 0, 1), self::CATEGORIES_GARDEES, true);
    }

    /**
     * Employeur par le caractère de l'unité ou par une tranche salariée (`01` à `53`, seule à
     * avoir un effectif approché non nul) ; le siège employeur s'ajoute au chargement, côté base.
     */
    public static function estEmployeur(?string $caractereEmployeur, int $effectifApproche): bool
    {
        return $caractereEmployeur === 'O' || $effectifApproche > 0;
    }
}
