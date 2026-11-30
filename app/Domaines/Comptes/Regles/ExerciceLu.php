<?php

namespace App\Domaines\Comptes\Regles;

use Carbon\CarbonImmutable;

/**
 * Un exercice d'un SIREN lu dans une source des comptes (jeu des ratios, stock de l'INPI) : ce que
 * `ExerciceRetenu` et `ExercicesDesSirens::ecrireParAnnee()` lisent pour choisir l'exercice de l'année.
 */
interface ExerciceLu
{
    public string $siren { get; }

    public CarbonImmutable $dateCloture { get; }

    /** Compte consolidé : il décrit le groupe, non l'unité du SIREN, et n'est jamais retenu. */
    public bool $consolide { get; }

    public function annee(): int;
}
