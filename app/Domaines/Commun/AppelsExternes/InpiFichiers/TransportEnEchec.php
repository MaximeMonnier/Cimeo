<?php

namespace App\Domaines\Commun\AppelsExternes\InpiFichiers;

use RuntimeException;

/**
 * Un échange avec le serveur FTP qui n'a pas abouti. Un refus (identifiants, droit, fichier
 * absent) ne se relance pas ; une coupure ou un délai dépassé, si.
 */
final class TransportEnEchec extends RuntimeException
{
    public function __construct(string $motif, public readonly bool $refus)
    {
        parent::__construct($motif);
    }
}
