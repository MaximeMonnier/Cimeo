<?php

namespace Tests\Support\Taches;

use App\Domaines\Commun\Taches\Tache;
use App\Models\Company;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use RuntimeException;

final class TacheParCleEssai extends Tache
{
    protected $signature = 'essai:par-cle';

    /** Rang, dans le passage, du lot qui lève une exception. */
    public ?int $lotQuiLeve = null;

    /** @var list<list<int>> clés de chaque lot reçu au dernier passage */
    public array $lots = [];

    /** @var Collection<int, Company>|null dernier lot reçu, tel quel */
    public ?Collection $dernierLot = null;

    /**
     * @param  Closure(): Builder<Company>  $selection
     */
    public function __construct(private readonly Closure $selection)
    {
        parent::__construct();
    }

    protected function executer(): void
    {
        $this->lots = [];

        $this->parcourirParCle(($this->selection)(), 2, function (Collection $lignes): void {
            $this->lots[] = $lignes->modelKeys();
            $this->dernierLot = $lignes;

            if (count($this->lots) === $this->lotQuiLeve) {
                throw new RuntimeException('coupure');
            }

            Company::query()->whereKey($lignes->modelKeys())->increment('effectifs');
            $this->traite($lignes->count());
        });
    }
}
