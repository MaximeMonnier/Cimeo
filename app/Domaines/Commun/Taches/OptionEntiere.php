<?php

namespace App\Domaines\Commun\Taches;

/**
 * Lecture d'une option de commande qui doit être un entier : l'appelant garde son geste d'échec
 * et son texte.
 */
trait OptionEntiere
{
    /**
     * La valeur de l'option `$nom`, ou `null` si ce n'est pas un entier d'au moins `$minimum`.
     */
    protected function optionEntiere(string $nom, int $minimum): ?int
    {
        $valeur = filter_var($this->option($nom), FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum]]);

        return $valeur === false ? null : $valeur;
    }
}
