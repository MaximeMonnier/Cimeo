<?php

namespace App\Domaines\Identite\Regles;

/**
 * Une valeur SIRENE non diffusée (`[ND]`, `[NON-DIFFUSIBLE]`) est vide (ADR-013).
 */
final class ValeurDiffusee
{
    private const NON_DIFFUSEES = ['[ND]', '[NON-DIFFUSIBLE]'];

    public static function lire(mixed $valeur): ?string
    {
        if (! is_scalar($valeur)) {
            return null;
        }

        $texte = trim((string) $valeur);

        if ($texte === '' || in_array(mb_strtoupper($texte), self::NON_DIFFUSEES, true)) {
            return null;
        }

        return $texte;
    }
}
