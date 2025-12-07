<?php

namespace App\Http\Integrations\AnnuaireEntreprises\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Récupère les informations d'une entreprise via son SIREN
 */
class GetCompanyRequest extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        protected string $siren
    ) {}

    /**
     * Endpoint de recherche par SIREN
     */
    public function resolveEndpoint(): string
    {
        return '/search';
    }

    /**
     * Query parameters pour recherche par SIREN
     */
    protected function defaultQuery(): array
    {
        return [
            'q' => $this->siren,
            'per_page' => 1, // On ne veut qu'un seul résultat
            'page' => 1,
        ];
    }
}
