<?php

namespace Tests\Support\Comparaison;

use App\Domaines\Commun\Comparaison\Comparable;

class ComparableEssai implements Comparable
{
    /**
     * @param  array<int|string, array<string, scalar|null>>  $anciens  par clé
     * @param  array<int|string, array<string, scalar|null>>  $nouveaux  par clé
     */
    public function __construct(
        protected array $anciens = [],
        protected array $nouveaux = [],
    ) {}

    public function cles(int $echantillon): iterable
    {
        return array_slice(array_keys($this->anciens), 0, $echantillon);
    }

    public function ancien(int|string $cle): array
    {
        return $this->anciens[$cle];
    }

    public function preparer(int|string $cle): mixed
    {
        return null;
    }

    public function nouveau(int|string $cle, mixed $prepare): array
    {
        return $this->nouveaux[$cle];
    }
}
