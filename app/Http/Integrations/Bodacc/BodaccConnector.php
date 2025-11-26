<?php

namespace App\Http\Integrations\Bodacc;

use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AcceptsJson;

class BodaccConnector extends Connector
{
    use AcceptsJson;

    /**
     * The Base URL of the API
     */
    public function resolveBaseUrl(): string
    {
        return 'https://bodacc-datadila.opendatasoft.com/api/';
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
