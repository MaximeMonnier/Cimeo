<?php

namespace App\Domaines\Identite\Portes;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Models\Company;

/**
 * Porte d'ajout d'une entreprise au suivi (ADR-013) : seule à restaurer une entreprise retirée ;
 * l'entreprise ajoutée passe en `manual`.
 */
final class AjouterEntreprise
{
    private const SOURCE_AJOUT = 'manual';

    public function __construct(private readonly EntrepriseDuSiren $entrepriseDuSiren) {}

    /**
     * @return Company|null null : SIREN mal formé, ou introuvable à l'INSEE
     *
     * @throws EchecAppelExterne
     */
    public function ajouter(string $siren): ?Company
    {
        $entreprise = $this->entrepriseDuSiren->obtenir($siren);

        if ($entreprise === null) {
            return null;
        }

        if ($entreprise->trashed()) {
            $entreprise->restore();
        }

        $entreprise->setAttribute('source', self::SOURCE_AJOUT);
        $entreprise->save();

        return $entreprise;
    }
}
