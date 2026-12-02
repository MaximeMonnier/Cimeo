<?php

namespace App\Domaines\Commun\Taches;

/**
 * Position d'une tâche qui parcourt une suite de phases, chacune par clé : `<phase>:<clé>` (`cibles:123`,
 * puis `autres:` au début de la phase suivante). La tâche pose `$phase` avant le parcours de chaque phase
 * et lit `$phaseFinie` après lui ; la position de la dernière phase finie s'efface.
 */
trait PositionEnPhases
{
    protected string $phase = '';

    protected bool $phaseFinie = false;

    /**
     * @return non-empty-list<string> noms des phases, dans l'ordre ; sans `:`
     */
    abstract protected function phases(): array;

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
    protected function phaseDeDepart(array $phases): int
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
