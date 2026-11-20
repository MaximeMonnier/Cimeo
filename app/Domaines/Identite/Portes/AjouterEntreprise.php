<?php

namespace App\Domaines\Identite\Portes;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Identite\Ecriture\IdentiteEntreprise;
use App\Models\Company;

/**
 * Porte d'ajout d'une entreprise au suivi (ADR-013) : seule à restaurer une entreprise retirée ;
 * l'entreprise ajoutée, présente ou créée, est en `manual`.
 */
final class AjouterEntreprise
{
    public function __construct(private readonly EntrepriseDuSiren $entrepriseDuSiren) {}

    /**
     * @return Company|null null : SIREN mal formé, ou introuvable à l'INSEE
     *
     * @throws EchecAppelExterne
     */
    public function ajouter(string $siren): ?Company
    {
        $entreprise = $this->entrepriseDuSiren->obtenirOuCreer($siren, IdentiteEntreprise::SOURCE_AJOUT);

        if ($entreprise !== null) {
            IdentiteEntreprise::ajouterAuSuivi($entreprise);
        }

        return $entreprise;
    }
}
