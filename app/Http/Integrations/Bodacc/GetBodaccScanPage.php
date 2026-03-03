<?php

namespace App\Http\Integrations\Bodacc;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Requête paginée BODACC pour le scan par année et type.
 * Distincte de GetBodaccAnnouncements pour supporter le filtre refine.familleavis
 * et la plage de dates sans modifier la requête existante.
 */
class GetBodaccScanPage extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        protected string $dateMin,
        protected string $dateMax,
        protected ?string $familleAvis = null,
        protected int $rows = 100,
        protected int $start = 0
    ) {}

    public function resolveEndpoint(): string
    {
        return '/records/1.0/search/';
    }

    protected function defaultQuery(): array
    {
        $query = "dateparution >= {$this->dateMin} AND dateparution <= {$this->dateMax}";

        $params = [
            'dataset' => 'annonces-commerciales',
            'q'       => $query,
            'rows'    => $this->rows,
            'start'   => $this->start,
            'sort'    => 'dateparution',
        ];

        // Filtre par famille d'avis (BODACC A = "Ventes et cessions", etc.)
        if ($this->familleAvis !== null) {
            $params['refine.familleavis'] = $this->familleAvis;
        }

        return $params;
    }
}
