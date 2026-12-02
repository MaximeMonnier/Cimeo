<?php

namespace App\Domaines\Scores\Regles\Signaux;

use App\Services\NafService;

/**
 * Famille NAF de l'entreprise (slug de `resources/naf/familles.json`).
 */
final class SecteurNaf
{
    public static function famille(NafService $naf, ?string $codeNaf): ?string
    {
        $code = $naf->toCanonical($codeNaf);

        return $code === null ? null : $naf->familleSlug($code);
    }
}
