<?php

namespace App\Domaines\Identite\Portes;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Insee\LireIdentite;
use App\Domaines\Commun\AppelsExternes\Porte;
use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Identite\Ecriture\IdentiteRegistre;
use App\Domaines\Identite\Regles\IdentiteSirene;
use Illuminate\Support\Facades\Date;

/**
 * Porte de l'ancien code vers l'identité d'un SIREN du registre (ADR-013) : lue à l'INSEE, écrite
 * sur toutes les lignes `bodacc_scan` de ce SIREN.
 */
final class RegistreDuSiren
{
    public function __construct(private readonly Porte $porte) {}

    /**
     * @return bool false : SIREN mal formé, ou introuvable à l'INSEE ; rien n'est écrit
     *
     * @throws EchecAppelExterne
     */
    public function enrichir(string $siren): bool
    {
        try {
            $sirenValide = Rattachement::valider($siren);
        } catch (SirenInvalide) {
            return false;
        }

        $identite = LireIdentite::lire($this->porte, $sirenValide);

        if ($identite === null) {
            return false;
        }

        IdentiteRegistre::ecrire(
            $sirenValide,
            IdentiteSirene::depuisApi($identite['uniteLegale'], $identite['etablissement']),
            Date::now(),
        );

        return true;
    }
}
