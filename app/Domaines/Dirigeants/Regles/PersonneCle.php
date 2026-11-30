<?php

namespace App\Domaines\Dirigeants\Regles;

use Illuminate\Support\Str;

/**
 * Clé d'une personne (ADR-015) : nom, prénoms et mois de naissance en majuscules, sans accents ni
 * espaces doubles. Elle reconnaît un mandat d'une lecture à l'autre, avec son code de fonction.
 */
final class PersonneCle
{
    private const LONGUEUR_MAX = 255;

    /**
     * @param  list<string>  $prenoms
     * @param  string|null  $naissance  `AAAA-MM-JJ` (le mois seul compte), plausible ou non ; null : illisible
     */
    public static function depuis(string $nom, array $prenoms, ?string $naissance): string
    {
        $mois = $naissance === null ? '' : substr($naissance, 0, 7);

        return mb_substr(implode('|', [self::normaliser($nom), self::normaliser(implode(' ', $prenoms)), $mois]), 0, self::LONGUEUR_MAX);
    }

    private static function normaliser(string $texte): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', Str::upper(Str::ascii($texte))));
    }
}
