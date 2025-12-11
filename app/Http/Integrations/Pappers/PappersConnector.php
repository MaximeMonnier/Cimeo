<?php

namespace App\Http\Integrations\Pappers;

use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AcceptsJson;

/**
 * API Pappers - Données d'entreprises françaises
 *
 * Documentation: https://www.pappers.fr/api/documentation
 */
class PappersConnector extends Connector
{
    use AcceptsJson;

    /**
     * URL de base de l'API
     */
    public function resolveBaseUrl(): string
    {
        return 'https://api.pappers.fr/v2';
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
            'timeout' => 60,
            'connect_timeout' => 10,
        ];
    }

    /**
     * Query parameters par défaut (API token)
     */
    protected function defaultQuery(): array
    {
        return [
            'api_token' => config('services.pappers.api_key'),
        ];
    }
}
