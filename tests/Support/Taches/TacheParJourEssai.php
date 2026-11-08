<?php

namespace Tests\Support\Taches;

use App\Domaines\Commun\Taches\Tache;
use Carbon\CarbonImmutable;

final class TacheParJourEssai extends Tache
{
    protected $signature = 'essai:par-jour';

    /** @var list<string> jours couverts au dernier passage */
    public array $jours = [];

    public function __construct(
        private readonly CarbonImmutable $premierJour,
        public CarbonImmutable $dernierJour,
    ) {
        parent::__construct();
    }

    protected function executer(): void
    {
        $this->jours = [];

        foreach ($this->joursACouvrir($this->premierJour, $this->dernierJour) as $jour) {
            $this->jours[] = $jour->toDateString();
            $this->jourCouvert($jour);
            $this->traite();
        }
    }
}
