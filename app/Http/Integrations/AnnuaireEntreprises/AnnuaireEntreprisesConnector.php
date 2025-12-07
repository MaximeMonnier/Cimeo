<?php

namespace App\Http\Integrations\AnnuaireEntreprises;

use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AcceptsJson;

/**
 * API Annuaire Entreprises (data.gouv.fr)
 *
 * API officielle gratuite et illimitée (200 req/min)
 * Documentation: https://api.gouv.fr/les-api/api-annuaire-entreprises
 */
class AnnuaireEntreprisesConnector extends Connector
{
    use AcceptsJson;

    /**
     * URL de base de l'API
     */
    public function resolveBaseUrl(): string
    {
        return 'https://recherche-entreprises.api.gouv.fr';
    }

    /**
     * Headers par défaut
     */
    protected function defaultHeaders(): array
    {
        return [
            'Accept' => 'application/json',
            'User-Agent' => 'M&A-Platform/1.0 (Laravel)',
        ];
    }

    /**
     * Configuration par défaut
     */
    protected function defaultConfig(): array
    {
        return [
            'timeout' => 30,
            'connect_timeout' => 10,
        ];
    }
}
