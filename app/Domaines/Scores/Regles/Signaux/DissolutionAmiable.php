<?php

namespace App\Domaines\Scores\Regles\Signaux;

use Carbon\CarbonImmutable;

/**
 * Une modification des deux ans qui précèdent `$au` annonce une dissolution ou une liquidation amiable.
 */
final class DissolutionAmiable
{
    /**
     * @param  iterable<Modification>  $modifications
     */
    public static function a(iterable $modifications, CarbonImmutable $au): bool
    {
        foreach (Modification::recentes($modifications, $au) as $modification) {
            if ($modification->cite(['dissolution', 'liquidation amiable'])) {
                return true;
            }
        }

        return false;
    }
}
