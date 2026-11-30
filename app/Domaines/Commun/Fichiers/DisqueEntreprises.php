<?php

namespace App\Domaines\Commun\Fichiers;

/**
 * Le disque des fichiers en masse du code réécrit (`config/filesystems.php`, volume
 * `app_entreprises` en prod, ADR-015) : son nom n'est écrit qu'ici.
 */
final class DisqueEntreprises
{
    public const NOM = 'entreprises';
}
