<?php

namespace App\Domaines\Scores\Regles\Signaux;

use Carbon\CarbonImmutable;

/**
 * Une modification des deux ans qui précèdent `$au` touche le siège.
 */
final class ChangementDeSiege
{
    public const MOTS = ['siège', 'siege'];

    /**
     * @param  iterable<Modification>  $modifications
     */
    public static function a(iterable $modifications, CarbonImmutable $au): bool
    {
        foreach (Modification::recentes($modifications, $au) as $modification) {
            if ($modification->cite(self::MOTS)) {
                return true;
            }
        }

        return false;
    }
}
