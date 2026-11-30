<?php

namespace App\Domaines\Dirigeants\Taches;

use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Dirigeants\Ecriture\RepriseAnciensDirigeants;

/**
 * Chaque nuit (#552), jusqu'à ce que plus aucun mandat de l'ancien code ne reste (mesure M7,
 * `database/audit/mesures-lot7.sql`), puis retirée. `--essai` compte sans rien écrire ; l'essai
 * compte les mandats sans SIREN à part, avant qu'ils puissent entrer parmi les effaçables.
 */
final class ReprendreAnciensDirigeants extends Tache
{
    private const TAILLE_LOT = 1000;

    protected $signature = 'dirigeants:reprendre-anciens {--essai : compte sans rien écrire}';

    protected $description = 'Rend leur SIREN aux mandats de l\'ancien code et efface ses mandats fermés des SIREN que le nouveau code couvre';

    public function chaine(): ?string
    {
        return 'nuit';
    }

    /**
     * Après les tâches de la nuit qui écrivent les mandats : le complément de la Recherche
     * d'entreprises, qui couvre un SIREN, et le rattachement, qui rend son SIREN à un mandat.
     *
     * @return list<string>
     */
    public function apres(): array
    {
        return ['procedures:qualifier-entreprises', 'dirigeants:completer-annuaire', 'dirigeants:rattacher'];
    }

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
