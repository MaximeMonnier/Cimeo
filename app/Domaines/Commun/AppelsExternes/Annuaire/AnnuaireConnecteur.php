<?php

namespace App\Domaines\Commun\AppelsExternes\Annuaire;

use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AcceptsJson;

/**
 * API Recherche d'entreprises (api.gouv.fr), servie par le frontal de data.gouv.fr.
 *
 * Délais courts : trois envois et leurs pauses tiennent sous le délai de nginx d'une page.
 */
final class AnnuaireConnecteur extends Connector
{
    use AcceptsJson;

    public function resolveBaseUrl(): string
    {
        return 'https://recherche-entreprises.api.gouv.fr';
    }

    /**
     * @return array<string, int>
     */
    protected function defaultConfig(): array
    {
        return [
            'timeout' => 10,
            'connect_timeout' => 5,
        ];
    }
}
