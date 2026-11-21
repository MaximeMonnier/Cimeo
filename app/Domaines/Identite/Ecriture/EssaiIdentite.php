<?php

namespace App\Domaines\Identite\Ecriture;

use App\Models\RattachementEnAttente;
use Carbon\CarbonInterface;

/**
 * Seul code qui écrit `rattachements_en_attente.identite_essai_le` (règle 1 de l'ADR-010,
 * ADR-013) : le dernier essai sans réponse de l'INSEE pour un SIREN en attente.
 */
final class EssaiIdentite
{
    /**
     * Daté sur chaque ligne du SIREN, quel que soit le domaine qui l'attend.
     */
    public static function sansReponse(string $siren, CarbonInterface $le): void
    {
        RattachementEnAttente::query()->where('siren', $siren)->update(['identite_essai_le' => $le]);
    }
}
