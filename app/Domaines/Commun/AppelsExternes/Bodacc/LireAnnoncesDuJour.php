<?php

namespace App\Domaines\Commun\AppelsExternes\Bodacc;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Une page des annonces d'un jour de parution et d'une famille, éventuellement d'un département.
 */
final class LireAnnoncesDuJour extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        private readonly string $jour,
        private readonly string $famille,
        private readonly ?string $departement = null,
        private readonly int $lignes = 100,
        private readonly int $debut = 0,
        private readonly bool $facetteDepartement = false,
    ) {}

    public function resolveEndpoint(): string
    {
        return '/records/1.0/search/';
    }

    /**
     * @return array<string, int|string>
     */
    protected function defaultQuery(): array
    {
        $parametres = [
            'dataset' => 'annonces-commerciales',
            'q' => "dateparution >= {$this->jour} AND dateparution <= {$this->jour}",
            'refine.familleavis' => $this->famille,
            'rows' => $this->lignes,
            'start' => $this->debut,
            'sort' => 'numeroannonce',
        ];

        if ($this->departement !== null) {
            $parametres['refine.numerodepartement'] = $this->departement;
        }

        if ($this->facetteDepartement) {
            $parametres['facet'] = 'numerodepartement';
        }

        return $parametres;
    }
}
