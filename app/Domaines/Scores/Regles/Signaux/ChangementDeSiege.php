<?php

namespace App\Domaines\Scores\Regles\Signaux;

use Carbon\CarbonImmutable;

/**
 * Une modification des deux ans qui précèdent `$au` touche le siège.
 */
final class ChangementDeSiege
{
    /**
     * @param  iterable<Modification>  $modifications
     */
    public static function a(iterable $modifications, CarbonImmutable $au): bool
    {
        foreach (Modification::recentes($modifications, $au) as $modification) {
            if ($modification->cite(['siège', 'siege'])) {
                return true;
            }
        }

        return false;
    }
}
