<?php

namespace App\Http\Integrations\Bodacc;

use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AcceptsJson;

/**
 * Connecteur BODACC dédié au scan annuel — sans cache.
 *
 * Distinct de BodaccConnector (24h cache) car le scan pagine des milliers
 * de pages avec des paramètres différents : mettre en cache chaque page
 * retarderait les mises à jour et bloquerait les retries sur réponse vide.
 */
class BodaccScanConnector extends Connector
{
    use AcceptsJson;

    public function resolveBaseUrl(): string
    {
        return 'https://bodacc-datadila.opendatasoft.com/api/';
    }

    protected function defaultConfig(): array
    {
        return [
            'timeout'         => 60,  // Scan peut être lent sur beaucoup de pages
            'connect_timeout' => 15,
        ];
    }
}
