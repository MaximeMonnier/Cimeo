<?php

namespace App\Http\Integrations\Infogreffe\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Récupère les comptes annuels déposés au greffe pour un SIREN donné
 *
 * GET /api/records/1.0/search/?dataset=comptes-annuels&q={siren}&rows=10
 */
class GetComptesAnnuelsRequest extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        protected string $siren
    ) {}

    public function resolveEndpoint(): string
    {
        return '/api/records/1.0/search/';
    }

    protected function defaultQuery(): array
    {
        return [
            'dataset' => 'comptes-annuels',
            'q'       => $this->siren,
            'rows'    => 10,
        ];
    }
}
