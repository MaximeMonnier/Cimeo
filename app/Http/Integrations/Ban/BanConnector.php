<?php

namespace App\Http\Integrations\Ban;

use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AcceptsJson;

/**
 * API BAN — Base Adresse Nationale (adresse.data.gouv.fr)
 *
 * API officielle gratuite et sans authentification
 * Documentation: https://adresse.data.gouv.fr/api-doc/adresse
 */
class BanConnector extends Connector
{
    use AcceptsJson;

    public function resolveBaseUrl(): string
    {
        return 'https://api-adresse.data.gouv.fr';
    }

    protected function defaultHeaders(): array
    {
        return [
            'Accept' => 'application/json',
            'User-Agent' => 'M&A-Platform/1.0 (Laravel)',
        ];
    }

    protected function defaultConfig(): array
    {
        return [
            'timeout' => 30,
            'connect_timeout' => 10,
        ];
    }
}
