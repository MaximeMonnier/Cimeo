<?php

namespace App\Domaines\Commun\AppelsExternes;

use RuntimeException;
use Throwable;

/**
 * Réponse refusée ou mal formée, ou erreur réseau : jamais une valeur vide (règle 2 de l'ADR-010).
 */
final class EchecAppelExterne extends RuntimeException
{
    public function __construct(
        public readonly string $service,
        public readonly ?int $statut,
        public readonly string $motif,
        ?Throwable $precedente = null,
    ) {
        parent::__construct("Appel externe en échec ({$service}) : {$motif}", 0, $precedente);
    }
}
