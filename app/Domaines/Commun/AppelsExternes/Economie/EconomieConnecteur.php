<?php

namespace App\Domaines\Commun\AppelsExternes\Economie;

use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AcceptsJson;

/**
 * API Explore (opendatasoft) de data.economie.gouv.fr, sans cache : un jeu relu doit l'être pour
 * de bon. Porte le jeu des ratios financiers BCE / INPI (ADR-015).
 */
final class EconomieConnecteur extends Connector
{
    use AcceptsJson;

    public const SERVICE = 'economie';

    public const SERVICE_FICHIERS = 'economie_fichiers';

    public const JEU = 'ratios_inpi_bce';

    public function resolveBaseUrl(): string
    {
        return 'https://data.economie.gouv.fr/api/explore/v2.1';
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
