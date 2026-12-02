<?php

namespace App\Domaines\Comptes\Taches;

use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Comptes\Ecriture\ExercicesEnDouble;

/**
 * Chaque nuit, garde la règle d'un exercice par année (R38, #550) : efface les lignes de
 * `financial_data` qu'une année garde en trop, la clôture la plus tardive retenue. Les écrivains
 * n'effacent qu'en repassant sur une année ; celle-ci reprend les années qu'aucune source ne
 * réécrit. `--essai` compte sans rien écrire. Sans position enregistrée (règle 4 de l'ADR-010) :
 * interrompue, elle repart du début et ne trouve que ce qui reste en trop.
 */
final class ReprendreExercicesEnDouble extends Tache
{
    private const TAILLE_LOT = 1000;

    protected $signature = 'comptes:reprendre-exercices-en-double {--essai : compte sans rien écrire}';

    protected $description = 'Efface les exercices qu\'une année garde en trop, la clôture la plus tardive retenue';

    public function chaine(): ?string
    {
        return 'nuit';
    }

    /**
     * Après la qualification, comme chaque tâche des comptes ; elle ne dépend d'aucun chargement des
     * comptes, qui ne crée pas de doublon : un chargement en échec ne l'arrête pas.
     *
     * @return list<string>
     */
    public function apres(): array
    {
        return ['procedures:qualifier-entreprises'];
    }

    protected function executer(): void
    {
        $essai = (bool) $this->option('essai');
        $annees = 0;
        $lignes = 0;
        $dernier = null;

        do {
            $sirens = ExercicesEnDouble::sirensApres($dernier, self::TAILLE_LOT);
            $enTrop = ExercicesEnDouble::enTrop($sirens);
            $annees += ExercicesEnDouble::annees($enTrop);
            $lignes += $essai ? count($enTrop) : ExercicesEnDouble::effacer($enTrop);
            $dernier = $sirens[array_key_last($sirens)] ?? $dernier;
        } while (count($sirens) === self::TAILLE_LOT);

        if ($essai) {
            $this->line('Essai à blanc : rien n\'est écrit.');
            $this->line("années en double : {$annees}, lignes à effacer : {$lignes}");

            return;
        }

        $this->traite($lignes);
        $this->line("années en double : {$annees}, lignes effacées : {$lignes}");
    }
}
