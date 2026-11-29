<?php

namespace App\Domaines\Dirigeants\Ecriture;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Rne\ClientRne;
use App\Domaines\Commun\AppelsExternes\Rne\CoupureRne;
use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Dirigeants\Regles\FicheMalFormee;
use App\Domaines\Dirigeants\Regles\FicheRne;
use Carbon\CarbonInterface;

/**
 * Relit la fiche d'un SIREN au RNE et l'écrit : mandats, capital et opposition ; un SIREN que le
 * RNE ignore est daté, pour n'être réessayé qu'après 30 jours. Rien ne s'écrit avant que la
 * réponse soit réussie et de la forme attendue (règle 2 de l'ADR-010).
 */
final class RafraichissementRne
{
    public function __construct(private readonly ClientRne $client) {}

    /**
     * @return FicheRne|null null : le RNE ignore ce SIREN, daté
     *
     * @throws SirenInvalide
     * @throws EchecAppelExterne
     * @throws CoupureRne
     * @throws FicheMalFormee
     */
    public function rafraichir(string $siren, CarbonInterface $le): ?FicheRne
    {
        $siren = Rattachement::valider($siren);
        $reponse = $this->client->fiche($siren);

        if ($reponse === null) {
            EssaisDirigeants::rneIntrouvable($siren, $le);

            return null;
        }

        $fiche = FicheRne::depuis($reponse);
        EcritureDirigeants::ecrire($siren, $fiche, $le);

        return $fiche;
    }
}
