<?php

namespace App\Domaines\Commun\Regles;

/**
 * Empreinte stable des entrées d'un calcul : une ligne dont l'empreinte stockée égale celle de ses
 * entrées d'aujourd'hui n'a rien à recalculer (ADR-016, « Recalcul au changement »). Règle pure.
 */
final class Empreinte
{
    /**
     * Les entrées se lisent dans l'ordre donné ; `null` vaut la chaîne vide, un booléen `1` ou `0`.
     *
     * @param  list<string|int|float|bool|null>  $entrees
     */
    public static function de(array $entrees): string
    {
        return md5(implode('|', array_map(
            static fn (string|int|float|bool|null $entree): string => is_bool($entree) ? (string) (int) $entree : (string) $entree,
            $entrees,
        )));
    }
}
