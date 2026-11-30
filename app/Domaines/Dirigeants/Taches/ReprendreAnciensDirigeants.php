<?php

namespace App\Domaines\Dirigeants\Taches;

use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Dirigeants\Ecriture\RepriseAnciensDirigeants;

/**
 * Lancée à la main, une fois, après les premiers passages du RNE (#534) : hors de toute chaîne.
 * `--essai` compte sans rien écrire ; l'essai compte les mandats sans SIREN à part, avant qu'ils
 * puissent entrer parmi les effaçables.
 */
final class ReprendreAnciensDirigeants extends Tache
{
    private const TAILLE_LOT = 1000;

    protected $signature = 'dirigeants:reprendre-anciens {--essai : compte sans rien écrire}';

    protected $description = 'Rend leur SIREN aux mandats de l\'ancien code et efface ses mandats fermés des SIREN que le nouveau code couvre';

    protected function executer(): void
    {
        if ($this->option('essai')) {
            $this->line('Essai à blanc : rien n\'est écrit.');
            $this->line('mandats sans SIREN à remplir : '.RepriseAnciensDirigeants::sansSiren()->count());
            $this->line('mandats anciens à effacer : '.RepriseAnciensDirigeants::effacables()->count());
            $this->line('mandats anciens gardés : '.RepriseAnciensDirigeants::gardes()->count());

            return;
        }

        $remplis = RepriseAnciensDirigeants::remplirSiren();
        $effaces = RepriseAnciensDirigeants::effacer(self::TAILLE_LOT);
        $this->traite($remplis + $effaces);

        $this->line("mandats sans SIREN remplis : {$remplis}");
        $this->line("mandats anciens effacés : {$effaces}");
        $this->line('mandats anciens gardés : '.RepriseAnciensDirigeants::gardes()->count());
    }
}
