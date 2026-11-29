<?php

namespace App\Domaines\Dirigeants\Regles;

use RuntimeException;

/**
 * Fiche du RNE sans `formality.content` : rien ne s'écrit, l'échec se compte (règle 2 de l'ADR-010).
 */
final class FicheMalFormee extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Fiche du RNE mal formée : formality.content absent ou vide.');
    }
}
