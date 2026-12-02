<?php

namespace App\Domaines\Scores\Regles\Signaux;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Années depuis la création de l'entreprise, à la date `$au` (R18).
 */
final class Anciennete
{
    /** Avant cette date, la création est un défaut par défaut des sources (1900-01-01), pas une date. */
    private const PREMIERE_DATE_ADMISE = '1901-01-01';

    /**
     * @param  list<CarbonInterface|null>  $creations  les dates de création connues, la plus sûre d'abord
     * @return int|null null : aucune date entre 1901 et `$au`
     */
    public static function enAnnees(array $creations, CarbonImmutable $au): ?int
    {
        foreach ($creations as $creation) {
            if ($creation === null || $creation->toDateString() < self::PREMIERE_DATE_ADMISE || $creation->toDateString() > $au->toDateString()) {
                continue;
            }

            // Années révolues : la partie entière de l'écart.
            return (int) $creation->diffInYears($au);
        }

        return null;
    }
}
