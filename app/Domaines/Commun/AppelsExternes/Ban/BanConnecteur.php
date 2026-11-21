<?php

namespace App\Domaines\Commun\AppelsExternes\Ban;

use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AcceptsJson;

/**
 * API de la Base adresse nationale, sans cache : une adresse essayée doit l'être pour de bon.
 */
final class BanConnecteur extends Connector
{
    use AcceptsJson;

    public function resolveBaseUrl(): string
    {
        return 'https://api-adresse.data.gouv.fr';
    }

    /**
     * @return array<string, int>
     */
    protected function defaultConfig(): array
    {
        return [
            'timeout' => 30,
            'connect_timeout' => 10,
        ];
    }
}
