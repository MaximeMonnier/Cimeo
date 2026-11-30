<?php

namespace App\Domaines\Dirigeants\Portes;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Rne\CoupureRne;
use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Dirigeants\Ecriture\ComplementDirigeants;
use App\Domaines\Dirigeants\Ecriture\RafraichissementRne;
use App\Domaines\Dirigeants\Ecriture\RegistreDirigeants;
use App\Domaines\Dirigeants\Regles\EchecsRne;
use App\Domaines\Dirigeants\Regles\FicheMalFormee;
use App\Domaines\Dirigeants\Regles\FicheRne;
use App\Models\CompanyOfficer;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;

/**
 * Porte de l'ancien code vers les dirigeants d'un SIREN (ADR-015) : le RNE d'abord, puis la
 * Recherche d'entreprises s'il ne rend aucun mandat, puis le registre des annonces de ce SIREN.
 * Aucune entreprise n'est créée : un SIREN absent de `companies` s'écrit par SIREN, sans `company_id`.
 */
final class DirigeantsDuSiren
{
    public function __construct(
        private readonly RafraichissementRne $rne,
        private readonly ComplementDirigeants $complement,
    ) {}

    /**
     * @return Collection<int, CompanyOfficer>|null les mandats actifs, dans l'ordre d'écriture ; null : SIREN
     *                                              mal formé, ou inconnu du RNE et de la Recherche d'entreprises
     *
     * @throws EchecAppelExterne le RNE ou la Recherche d'entreprises est en panne, ou la fiche mal formée : rien n'est écrit pour elle
     */
    public function rafraichir(string $siren): ?Collection
    {
        try {
            $siren = Rattachement::valider($siren);
        } catch (SirenInvalide) {
            return null;
        }

        $le = Date::now();
        $fiche = $this->lireLeRne($siren, $le);

        $aDesMandats = $fiche !== null && $fiche->mandats !== [];
        $connuDeLAnnuaire = true;

        if (! $aDesMandats) {
            $connuDeLAnnuaire = $this->complement->completer($siren, $le) !== null;
        }

        if ($fiche === null && ! $connuDeLAnnuaire) {
            return null;
        }

        RegistreDirigeants::ecrire([$siren], $le);

        return CompanyOfficer::query()->where('siren', $siren)->where('is_active', true)->orderBy('id')->get();
    }

    /**
     * Le dernier passage du nouveau code sur les mandats d'un SIREN : ce que les fiches disent
     * « fait ». Une ville connue ou un mandat de l'ancien code ne le disent pas.
     */
    public static function lusLe(string $siren): ?string
    {
        $le = CompanyOfficer::query()->where('siren', $siren)->max('dirigeants_maj_le');

        return $le === null ? null : (string) $le;
    }

    /**
     * @throws EchecAppelExterne
     */
    private function lireLeRne(string $siren, CarbonInterface $le): ?FicheRne
    {
        try {
            return $this->rne->rafraichir($siren, $le);
        } catch (CoupureRne $coupure) {
            throw EchecsRne::coupure($coupure);
        } catch (FicheMalFormee $erreur) {
            throw EchecsRne::ficheMalFormee($erreur);
        }
    }
}
