<?php

namespace App\Http\Integrations\Pappers\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Récupère les informations complètes d'une entreprise via Pappers
 */
class GetCompanyRequest extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        protected string $siren
    ) {}

    /**
     * Endpoint pour récupérer une entreprise
     */
    public function resolveEndpoint(): string
    {
        return '/entreprise';
    }

    /**
     * Query parameters pour la requête
     */
    protected function defaultQuery(): array
    {
        return [
            'siren' => $this->siren,
            // Inclure toutes les données disponibles
            'representants' => 'true',
            'beneficiaires' => 'true',
            'finances' => 'true',
            'format_publications_bodacc' => 'objet',
            'format_conventions_collectives' => 'objet',
            'format_marques' => 'objet',
        ];
    }
}
