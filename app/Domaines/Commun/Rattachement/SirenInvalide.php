<?php

namespace App\Domaines\Commun\Rattachement;

use InvalidArgumentException;

/**
 * SIREN mal formé : rien n'est écrit ; la lecture du BODACC compte l'annonce à part (ADR-012),
 * les portes de l'identité tiennent le SIREN pour introuvable (ADR-013).
 */
final class SirenInvalide extends InvalidArgumentException
{
    public function __construct(public readonly string $siren)
    {
        parent::__construct("SIREN invalide : « {$siren} »");
    }
}
