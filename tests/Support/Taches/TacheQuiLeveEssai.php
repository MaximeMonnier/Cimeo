<?php

namespace Tests\Support\Taches;

use App\Domaines\Commun\Taches\Tache;
use RuntimeException;

final class TacheQuiLeveEssai extends Tache
{
    protected $signature = 'essai:leve';

    protected function executer(): void
    {
        throw new RuntimeException('tout casse');
    }
}
