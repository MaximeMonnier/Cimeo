<?php

namespace App\Domaines\Scores\Portes;

use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Scores\Ecriture\Vendeurs;
use App\Models\VendeurScore;

/**
 * Porte de l'ancien code vers le score vendeur d'un SIREN : le bouton « Recalculer » de la fiche y sera branché à la
 * bascule (#576) et lira la même note que la tâche de nuit, par la même écriture (`Vendeurs::calculer()`), à la date
 * d'aujourd'hui (R53).
 */
final class ScoreDuSiren
{
    /**
     * @return VendeurScore|null null : SIREN mal formé, ou entreprise hors de la population vendeur (société de
     *                           détention comprise) : sa ligne est alors retirée, comme le fera la nuit
     */
    public function calculer(string $siren): ?VendeurScore
    {
        try {
            $siren = Rattachement::valider($siren);
        } catch (SirenInvalide) {
            return null;
        }

        Vendeurs::calculer([$siren], Vendeurs::aujourdhui());

        return VendeurScore::query()->where('siren', $siren)->first();
    }
}
