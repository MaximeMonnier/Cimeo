<?php

namespace App\Domaines\Commun\Taches;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Tâche bornée qui parcourt une suite de phases, chacune par clé : la position écrite est
 * `<phase>:<clé>` (`cibles:123`, puis `autres:` au début de la phase suivante). Une phase finie, la
 * suivante prend la limite qui reste ; la dernière finie, le passage suivant repart de la première.
 * Le parcours de chaque phase est celui de `parcourirParCleBorne()`.
 */
abstract class TacheEnPhases extends Tache
{
    private string $phase = '';

    private bool $phaseFinie = false;

    /**
     * @return non-empty-list<string> noms des phases, dans l'ordre ; sans `:`
     */
    abstract protected function phases(): array;

    /**
     * @return Builder<Model> les lignes de la phase
     */
    abstract protected function requete(string $phase): Builder;

    /**
     * @return bool vrai : ligne traitée ; faux : ligne passée, hors de la limite. Une exception est
     *              un échec compté, comme pour `parcourirParCleBorne()`.
     */
    abstract protected function traiterLigne(string $phase, Model $ligne): bool;

    /**
     * Ajouté à la journalisation d'un échec, pour retrouver la ligne.
     *
     * @return array<string, mixed>
     */
    protected function contexteLigne(Model $ligne): array
    {
        return [];
    }

    protected function executer(): void
    {
        $limite = $this->limite();

        if ($limite === null) {
            return;
        }

        $phases = $this->phases();
        $depart = $this->phaseDeDepart($phases);
        $restant = $limite;

        foreach (array_slice($phases, $depart) as $phase) {
            $this->phase = $phase;
            $this->phaseFinie = false;
            $essais = 0;

            $this->parcourirParCleBorne(
                $this->requete($phase),
                $restant,
                function (Model $ligne) use ($phase, &$essais): bool {
                    $essais++;
                    $traitee = $this->traiterLigne($phase, $ligne);

                    if (! $traitee) {
                        $essais--;
                    }

                    return $traitee;
                },
                fn (Model $ligne): array => $this->contexteLigne($ligne),
            );

            $restant -= $essais;

            if (! $this->phaseFinie || $restant <= 0) {
                return;
            }
        }
    }

    /**
     * La clé de la phase en cours seulement : la position d'une autre phase ne sert pas ici.
     */
    protected function position(): ?string
    {
        [$phase, $cle] = $this->lirePosition();

        return $phase === $this->phase && $cle !== '' ? $cle : null;
    }

    /**
     * Une clé : la position de la phase en cours. `null` : la phase est finie, la position passe au
     * début de la suivante, ou s'efface après la dernière.
     */
    protected function avancer(?string $position): void
    {
        if ($position !== null) {
            parent::avancer("{$this->phase}:{$position}");

            return;
        }

        $this->phaseFinie = true;
        $suivante = $this->phases()[array_search($this->phase, $this->phases(), true) + 1] ?? null;

        parent::avancer($suivante === null ? null : "{$suivante}:");
    }

    /**
     * @param  non-empty-list<string>  $phases
     */
    private function phaseDeDepart(array $phases): int
    {
        $rang = array_search($this->lirePosition()[0], $phases, true);

        return $rang === false ? 0 : $rang;
    }

    /**
     * @return array{string, string} la phase et la clé écrites ; vides sans position
     */
    private function lirePosition(): array
    {
        $ecrite = parent::position();

        if ($ecrite === null || ! str_contains($ecrite, ':')) {
            return ['', ''];
        }

        [$phase, $cle] = explode(':', $ecrite, 2);

        return [$phase, $cle];
    }
}
