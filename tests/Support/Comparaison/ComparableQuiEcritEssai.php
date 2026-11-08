<?php

namespace Tests\Support\Comparaison;

use App\Models\CronRun;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ComparableQuiEcritEssai extends ComparableEssai
{
    public function __construct(
        private readonly bool $leveApresEcriture = false,
        private readonly bool $laisseUneTransactionOuverte = false,
    ) {
        parent::__construct([1 => ['colonne' => 'a']]);
    }

    public function nouveau(int|string $cle, mixed $prepare): array
    {
        if ($this->laisseUneTransactionOuverte) {
            DB::beginTransaction();
        }

        CronRun::query()->create(['command' => 'essai:banc', 'status' => 'success', 'ran_at' => now()]);

        if ($this->leveApresEcriture) {
            throw new RuntimeException('échec après écriture');
        }

        return ['colonne' => 'a'];
    }
}
