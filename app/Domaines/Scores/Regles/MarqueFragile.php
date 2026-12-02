<?php

namespace App\Domaines\Scores\Regles;

use App\Domaines\Procedures\Regles\Etat;
use App\Models\FinancialData;

/**
 * La marque « fragile » d'une entreprise : la valeur de `companies.health_status` (ADR-012, ADR-016).
 * `in_difficulty` vaut fragile (plan en cours, perte ou capitaux propres négatifs au dernier exercice
 * connu), `unknown` vaut sans difficulté connue. Règle pure.
 */
final class MarqueFragile
{
    public const LIQUIDATION = 'liquidation';

    public const REDRESSEMENT = 'judicial_recovery';

    public const PROCEDURE = 'collective_procedure';

    public const EN_DIFFICULTE = 'in_difficulty';

    public const INCONNUE = 'unknown';

    public static function sante(?string $procedureEtat, ?string $procedureType, ?FinancialData $dernierExercice): string
    {
        if ($procedureEtat === Etat::EN_COURS) {
            return match ($procedureType) {
                Etat::LIQUIDATION => self::LIQUIDATION,
                Etat::REDRESSEMENT => self::REDRESSEMENT,
                default => self::PROCEDURE,
            };
        }

        if ($procedureEtat === Etat::SOUS_PLAN || self::enPerte($dernierExercice)) {
            return self::EN_DIFFICULTE;
        }

        return self::INCONNUE;
    }

    public static function estFragile(string $sante): bool
    {
        return $sante === self::EN_DIFFICULTE;
    }

    private static function enPerte(?FinancialData $exercice): bool
    {
        return $exercice !== null && (($exercice->profit ?? 0) < 0 || ($exercice->equity ?? 0) < 0);
    }
}
