<?php

namespace App\Http\Integrations\BodaccConnector;

use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AcceptsJson;

class Bodacc extends Connector
{
    use AcceptsJson;

    /**
     * The Base URL of the API
     */
    public function resolveBaseUrl(): string
    {
        return 'https://api.bodacc.fr/api/v1';
    }

    /**
     * Default headers for every request
     */
    protected function defaultHeaders(): array
    {
        return [];
    }

    /**
     * Default HTTP client options
     */
    protected function defaultConfig(): array
    {
        return [];
    }
}
