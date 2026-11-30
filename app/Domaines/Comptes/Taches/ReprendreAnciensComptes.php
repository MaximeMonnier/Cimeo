<?php

namespace App\Domaines\Comptes\Taches;

use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Comptes\Ecriture\RepriseAnciensComptes;

/**
 * Lancée à la main, une fois, après le premier chargement des ratios (#534) : hors de toute chaîne.
 * `--essai` compte sans rien écrire.
 */
final class ReprendreAnciensComptes extends Tache
{
    private const TAILLE_LOT = 1000;

    protected $signature = 'comptes:reprendre-anciens {--essai : compte sans rien écrire}';

    protected $description = 'Efface les comptes de l\'ancien import INPI, vide son bilan décalé et rend leur SIREN aux lignes écrites sans lui';

    protected function executer(): void
    {
        if ($this->option('essai')) {
            $this->line('Essai à blanc : rien n\'est écrit.');
            $this->line('lignes inpi à effacer : '.RepriseAnciensComptes::lignesInpi()->count());

            foreach (RepriseAnciensComptes::BILAN as $colonne) {
                $this->line("{$colonne} de l'ancien code à vider : ".RepriseAnciensComptes::bilansAnciens($colonne)->count());
            }

            $this->line('lignes sans SIREN à remplir : '.RepriseAnciensComptes::sansSiren()->count());
            $this->line('lignes sans SIREN à effacer, exercice repris par le nouveau code : '.RepriseAnciensComptes::doublonsSansSiren()->count());

            return;
        }

        $effacees = RepriseAnciensComptes::effacerLignesInpi(self::TAILLE_LOT);
        $videes = RepriseAnciensComptes::viderBilansAnciens();
        $doublons = RepriseAnciensComptes::effacerDoublonsSansSiren(self::TAILLE_LOT);
        $remplies = RepriseAnciensComptes::remplirSiren(self::TAILLE_LOT);
        $this->traite($effacees + $videes + $doublons + $remplies);

        $this->line("lignes inpi effacées : {$effacees}");
        $this->line("valeurs du bilan vidées : {$videes}");
        $this->line("lignes sans SIREN effacées, exercice repris par le nouveau code : {$doublons}");
        $this->line("lignes sans SIREN remplies : {$remplies}");
    }
}
