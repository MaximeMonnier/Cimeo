<?php

namespace App\Domaines\Commun\Taches;

final readonly class Bilan
{
    public function __construct(
        public int $traites,
        public int $echecs,
        public ?string $premiereErreur,
    ) {}
}
