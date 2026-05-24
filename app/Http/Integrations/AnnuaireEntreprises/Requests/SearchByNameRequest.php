<?php

namespace App\Http\Integrations\AnnuaireEntreprises\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;

class SearchByNameRequest extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        private string $searchTerm,
        private ?string $departement = null,
    ) {}

    public function resolveEndpoint(): string
    {
        return '/search';
    }

    protected function defaultQuery(): array
    {
        $params = [
            'q'        => $this->searchTerm,
            'per_page' => 5,
            'page'     => 1,
        ];

        if ($this->departement !== null) {
            $params['departement'] = $this->departement;
        }

        return $params;
    }
}
