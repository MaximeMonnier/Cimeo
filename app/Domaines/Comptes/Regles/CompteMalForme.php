<?php

namespace App\Domaines\Comptes\Regles;

use RuntimeException;

/**
 * Compte du stock de l'INPI sans SIREN de neuf chiffres ou sans date de clôture lisible : rien ne
 * s'écrit, l'échec se compte (règle 5 de l'ADR-010).
 */
final class CompteMalForme extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Compte du stock de l\'INPI mal formé : SIREN ou date de clôture illisible.');
    }
}
