<?php

namespace App\Domaines\Dirigeants\Regles;

/**
 * Lecture d'un champ texte d'une réponse (RNE, Recherche d'entreprises) : un nombre se lit en
 * texte, une chaîne vide ou faite d'espaces vaut absente.
 */
final class TexteLu
{
    public static function depuis(mixed $valeur): ?string
    {
        if (is_int($valeur)) {
            $valeur = (string) $valeur;
        }

        return is_string($valeur) && trim($valeur) !== '' ? trim($valeur) : null;
    }
}
