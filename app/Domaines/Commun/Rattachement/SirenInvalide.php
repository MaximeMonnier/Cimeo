<?php

namespace App\Domaines\Commun\Rattachement;

use InvalidArgumentException;

/**
 * SIREN mal formé : la tâche appelante le compte comme un échec, rien n'est écrit (ADR-011).
 */
final class SirenInvalide extends InvalidArgumentException
{
    public function __construct(public readonly string $siren)
    {
        parent::__construct("SIREN invalide : « {$siren} »");
    }
}
