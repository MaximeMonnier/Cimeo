<?php

namespace App\Http\Integrations\Infogreffe;

use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AcceptsJson;

/**
 * API Infogreffe Open Data — Comptes annuels des entreprises
 *
 * Documentation : https://data.infogreffe.fr/api/
 * Gratuit, clé optionnelle (rate limit plus strict sans clé : ~100/h)
 */
class InfogreffeConnector extends Connector
{
    use AcceptsJson;

    public function resolveBaseUrl(): string
    {
        return 'https://data.infogreffe.fr';
    }

    protected function defaultHeaders(): array
    {
        $headers = [
            'Accept'     => 'application/json',
            'User-Agent' => 'M&A-Platform/1.0 (Laravel)',
        ];

        $apiKey = config('services.infogreffe.api_key');
        if (!empty($apiKey)) {
            $headers['Authorization'] = 'Apikey ' . $apiKey;
        }

        return $headers;
    }

    protected function defaultConfig(): array
    {
        return [
            'timeout'         => 30,
            'connect_timeout' => 10,
        ];
    }
}
