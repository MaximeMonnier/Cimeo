<?php

namespace App\Domaines\Commun\AppelsExternes\Rne;

use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AcceptsJson;

/**
 * API du Registre national des entreprises (INPI). IPv4 forcé et proxy facultatif
 * `config('services.inpi.proxy')`, comme l'ancien connecteur : utile quand l'INPI bloque l'adresse
 * du serveur. Le jeton n'est pas gardé ici : `ClientRne` le tient le temps d'un passage (R80).
 */
final class RneConnecteur extends Connector
{
    use AcceptsJson;

    public function resolveBaseUrl(): string
    {
        return 'https://registre-national-entreprises.inpi.fr/api';
    }

    /**
     * @return array<string, int|string>
     */
    protected function defaultConfig(): array
    {
        $config = [
            'timeout' => 15,
            'connect_timeout' => 5,
            'force_ip_resolve' => 'v4',
        ];

        $proxy = config('services.inpi.proxy');

        if (is_string($proxy) && $proxy !== '') {
            $config['proxy'] = $proxy;
        }

        return $config;
    }
}
