<?php

namespace App\Domaines\Dirigeants\Taches;

use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Dirigeants\Ecriture\RepriseAnciensDirigeants;

/**
 * Chaque nuit (#552), jusqu'à ce que plus rien ne soit effaçable et que le complément ait essayé
 * toutes les entreprises, puis retirée (#555, ADR-015). `--essai` compte sans rien écrire.
 */
final class ReprendreAnciensDirigeants extends Tache
{
    private const TAILLE_LOT = 1000;

    protected $signature = 'dirigeants:reprendre-anciens {--essai : compte sans rien écrire}';

    protected $description = 'Efface les mandats de l\'ancien code des SIREN que le nouveau code couvre';

    public function chaine(): ?string
    {
        return 'nuit';
    }

    /**
     * Après la qualification et le rattachement des mandats. Pas après le complément de la Recherche
     * d'entreprises : il finit en échec dès qu'une entreprise échoue, et la reprise ne passerait
     * plus ; elle vient après lui dans l'ordre de la chaîne, et un SIREN qu'il couvre sans qu'elle
     * le voie est repris la nuit suivante.
     *
     * @return list<string>
     */
    public function apres(): array
    {
        return ['procedures:qualifier-entreprises', 'dirigeants:rattacher'];
    }

    protected function executer(): void
    {
        if ($this->option('essai')) {
            $this->line('Essai à blanc : rien n\'est écrit.');
            $this->line('mandats anciens à effacer : '.RepriseAnciensDirigeants::effacables()->count());
            $this->line('mandats anciens gardés : '.RepriseAnciensDirigeants::gardes()->count());

            return;
        }

        $effaces = RepriseAnciensDirigeants::effacer(self::TAILLE_LOT);
        $this->traite($effaces);

        $this->line("mandats anciens effacés : {$effaces}");
        $this->line('mandats anciens gardés : '.RepriseAnciensDirigeants::gardes()->count());
    }
}
