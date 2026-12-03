<?php

namespace App\Domaines\Scores\Ecriture;

/**
 * La forme des valeurs que les écritures du domaine `Scores` posent en colonnes : un texte vide vaut null, un détail
 * s'écrit en JSON sans faire échouer le lot.
 */
final class Colonnes
{
    /** Un texte rogné, null s'il est vide. */
    public static function texte(?string $valeur): ?string
    {
        $valeur = trim((string) $valeur);

        return $valeur === '' ? null : $valeur;
    }

    /**
     * Une valeur telle qu'elle s'écrit dans une colonne JSON : un caractère coupé ne fait pas échouer l'écriture de tout
     * le lot, il est remplacé (R53).
     *
     * @param  array<array-key, mixed>  $valeur
     */
    public static function enJson(array $valeur): string
    {
        return json_encode($valeur, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }
}
