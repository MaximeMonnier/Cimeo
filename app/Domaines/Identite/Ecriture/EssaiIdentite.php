<?php

namespace App\Domaines\Identite\Ecriture;

use App\Models\RattachementEnAttente;
use Carbon\CarbonInterface;

/**
 * Seul code qui écrit `rattachements_en_attente.identite_essai_le` (règle 1 de l'ADR-010,
 * ADR-013) : le dernier essai d'un SIREN en attente que l'INSEE dit introuvable (inconnu, non
 * diffusible ou mal formé). Une INSEE qui ne répond pas ne date rien : le SIREN est relu au tour suivant.
 */
final class EssaiIdentite
{
    /**
     * Daté sur chaque ligne du SIREN, quel que soit le domaine qui l'attend.
     */
    public static function introuvable(string $siren, CarbonInterface $le): void
    {
        RattachementEnAttente::query()->where('siren', $siren)->update(['identite_essai_le' => $le]);
    }
}
