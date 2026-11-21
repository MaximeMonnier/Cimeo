<?php

namespace App\Domaines\Identite\Portes;

use App\Domaines\Identite\Ecriture\IdentiteEntreprise;
use App\Models\Company;

/**
 * Porte de retrait du suivi (ADR-013) : une cible repasse en `bodacc`, gardée pour ses
 * procédures ; une autre entreprise est retirée.
 */
final class RetirerEntreprise
{
    public function retirer(Company $entreprise): void
    {
        IdentiteEntreprise::retirerDuSuivi($entreprise);
    }
}
