<?php

namespace App\Domaines\Commun\AppelsExternes\Bodacc;

use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AcceptsJson;

/**
 * API opendatasoft du BODACC, sans cache : un jour relu doit être relu pour de bon.
 */
final class BodaccConnecteur extends Connector
{
    use AcceptsJson;

    public function resolveBaseUrl(): string
    {
        return 'https://bodacc-datadila.opendatasoft.com/api/';
    }

    /**
     * @return array<string, int>
     */
    protected function defaultConfig(): array
    {
        return [
            'timeout' => 60,
            'connect_timeout' => 15,
        ];
    }
}
