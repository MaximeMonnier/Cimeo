<?php

namespace App\Domaines\Presse\Regles;

use Illuminate\Support\Str;

/**
 * Titre d'un article comparable à un autre (R76) : deux flux, ou deux journées, rendent le même
 * article sous un titre qui ne diffère que par la casse, les accents ou la ponctuation.
 */
final class TitreNormalise
{
    /**
     * Minuscules sans accent, ponctuation retirée, espaces réduites à une seule : `L'État : « Rachat » !` donne `l etat rachat`.
     */
    public static function de(string $titre): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($titre))));
    }
}
