<?php

namespace Tests\Support\Taches;

use App\Domaines\Commun\Taches\Tache;
use RuntimeException;

final class TacheQuiEchoueEssai extends Tache
{
    protected $signature = 'essai:echoue';

    protected function executer(): void
    {
        $this->traite();
        $this->echec('première cause', ['ligne' => 7]);
        $this->echec(new RuntimeException('seconde cause'));
    }
}
