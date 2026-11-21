<?php

namespace App\Domaines\Commun\AppelsExternes\DataGouv;

use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AcceptsJson;

/**
 * API de data.gouv.fr, sans cache : l'adresse des fichiers change chaque mois (ADR-013).
 * Les fichiers se téléchargent sur l'adresse complète de leur ressource (`TelechargerFichier`).
 */
final class DataGouvConnecteur extends Connector
{
    use AcceptsJson;

    public function resolveBaseUrl(): string
    {
        return 'https://www.data.gouv.fr/api/1/';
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
