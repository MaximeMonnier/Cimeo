<?php

namespace App\Domaines\Identite\Portes;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Insee\LireIdentite;
use App\Domaines\Commun\AppelsExternes\Porte;
use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Identite\Ecriture\IdentiteEntreprise;
use App\Domaines\Identite\Regles\IdentiteSirene;
use App\Models\Company;
use Illuminate\Support\Facades\Date;

/**
 * Porte de l'ancien code vers l'entreprise d'un SIREN (ADR-013) : rendue si elle existe, retirée
 * comprise, sinon lue à l'INSEE et créée.
 */
final class EntrepriseDuSiren
{
    /** Valeur par défaut de `companies.source`, celle que posait la consultation d'une fiche. */
    private const SOURCE_CREATION = 'bodacc';

    public function __construct(private readonly Porte $porte) {}

    /**
     * @return Company|null null : SIREN mal formé, ou introuvable à l'INSEE
     *
     * @throws EchecAppelExterne
     */
    public function obtenir(string $siren): ?Company
    {
        try {
            $sirenValide = Rattachement::valider($siren);
        } catch (SirenInvalide) {
            return null;
        }

        $entreprise = Company::withTrashed()->where('siren', $sirenValide)->first();

        if ($entreprise !== null) {
            return $entreprise;
        }

        $identite = LireIdentite::lire($this->porte, $sirenValide);

        if ($identite === null) {
            return null;
        }

        $le = Date::now();
        $colonnes = IdentiteSirene::colonnes(IdentiteSirene::depuisApi($identite['uniteLegale'], $identite['etablissement']), $le);

        return IdentiteEntreprise::creer($sirenValide, $colonnes, self::SOURCE_CREATION, $le);
    }
}
