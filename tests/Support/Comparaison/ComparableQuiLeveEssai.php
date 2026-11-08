<?php

namespace Tests\Support\Comparaison;

use RuntimeException;

class ComparableQuiLeveEssai extends ComparableEssai
{
    /**
     * @param  array<int|string, string>  $erreursDeLecture  message par clé
     * @param  array<int|string, string>  $erreursDePreparation  message par clé
     * @param  array<int|string, string>  $erreursDuCalcul  message par clé
     */
    public function __construct(
        array $anciens,
        array $nouveaux,
        private readonly array $erreursDeLecture = [],
        private readonly array $erreursDePreparation = [],
        private readonly array $erreursDuCalcul = [],
    ) {
        parent::__construct($anciens, $nouveaux);
    }

    public function ancien(int|string $cle): array
    {
        if (isset($this->erreursDeLecture[$cle])) {
            throw new RuntimeException($this->erreursDeLecture[$cle]);
        }

        return parent::ancien($cle);
    }

    public function preparer(int|string $cle): mixed
    {
        if (isset($this->erreursDePreparation[$cle])) {
            throw new RuntimeException($this->erreursDePreparation[$cle]);
        }

        return null;
    }

    public function nouveau(int|string $cle, mixed $prepare): array
    {
        if (isset($this->erreursDuCalcul[$cle])) {
            throw new RuntimeException($this->erreursDuCalcul[$cle]);
        }

        return parent::nouveau($cle, $prepare);
    }
}
