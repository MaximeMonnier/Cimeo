<?php

namespace App\Http\Integrations\InseeConnector;

use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AcceptsJson;

class Insee extends Connector
{
    use AcceptsJson;

    public function resolveBaseUrl(): string
    {
        return 'https://api.insee.fr/api-sirene/3.11';
    }

    protected function defaultHeaders(): array
    {
        return [
            'X-INSEE-Api-Key-Integration' => env('INSEE_API_KEY'),
            'Accept' => 'application/json',
        ];
    }
}
