<?php

namespace App\Domaines\Comptes\Taches;

use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Comptes\Ecriture\ComptesPdf;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;

/**
 * Remet à lire les bilans refusés depuis une date : leur fichier est déjà supprimé, leur ligne
 * s'efface, et `comptes:telecharger-bilans-pdf` les télécharge de nouveau à son passage sur la
 * cible. Lancée à la main, hors chaîne : du 2026-12-02 au 2026-12-04, chaque bilan d'un lot a été
 * refusé pour une demande que le modèle refusait (#611). Tout refus depuis la date est repris, ceux
 * d'après aussi, relus et payés une seconde fois : `--essai` les compte sans rien écrire.
 */
final class ReprendreBilansRefuses extends Tache
{
    protected $signature = 'comptes:reprendre-bilans-refuses
        {--depuis= : date des premiers refus à reprendre, AAAA-MM-JJ (UTC)}
        {--essai : compte sans rien écrire}';

    protected $description = 'Remet à télécharger et à lire les bilans en PDF refusés depuis une date';

    protected function executer(): void
    {
        $saisie = $this->option('depuis');
        $depuis = is_string($saisie) ? Date::createFromFormat('!Y-m-d', $saisie) : null;

        // Une date impossible (2026-02-30) se décale sans erreur : relue, elle diffère de la saisie.
        if (! $depuis instanceof CarbonInterface || $depuis->format('Y-m-d') !== $saisie) {
            $this->echec('--depuis attend une date AAAA-MM-JJ');

            return;
        }

        $refuses = ComptesPdf::refusesDepuis($depuis);

        if ($this->option('essai')) {
            $this->line('Essai à blanc : rien n\'est écrit.');
            $this->line('bilans refusés à reprendre : '.$refuses->count());

            return;
        }

        // Par clé : une ligne effacée ne décale pas la page suivante.
        foreach ($refuses->lazyById() as $pdf) {
            ComptesPdf::oublier($pdf);
            $this->traite();
        }
    }
}
