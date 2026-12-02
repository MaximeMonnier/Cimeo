<?php

namespace App\Domaines\Commun\Regles;

/**
 * Les mots qui disent, dans le texte d'une modification publiée, que la direction a changé : lus par
 * les dirigeants (entreprises à relire au RNE) et par les scores (signal de changement de dirigeant).
 */
final class MotsDeDirection
{
    public const MOTS = ['dirigeant', 'gérant', 'président', 'administration', 'représentant'];

    public static function dans(string $texte): bool
    {
        $texte = mb_strtolower($texte);

        foreach (self::MOTS as $mot) {
            if (str_contains($texte, $mot)) {
                return true;
            }
        }

        return false;
    }
}
