<?php

namespace App\Domaines\Commun\AppelsExternes\Insee;

use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AcceptsJson;

/**
 * API Sirene 3.11 de l'INSEE, sans cache : une identité relue doit l'être pour de bon (ADR-013).
 * Délai de 15 s par envoi, attente bornée de la limite en requête web (`attente_web_max_s`) :
 * une page qui attend l'INSEE répond avant le délai de nginx.
 */
final class InseeConnecteur extends Connector
{
    use AcceptsJson;

    public function resolveBaseUrl(): string
    {
        return 'https://api.insee.fr/api-sirene/3.11';
    }

    /**
     * @return array<string, string>
     */
    protected function defaultHeaders(): array
    {
        return [
            'X-INSEE-Api-Key-Integration' => (string) config('services.insee.cle'),
        ];
    }

    /**
     * @return array<string, int>
     */
    protected function defaultConfig(): array
    {
        return [
            'timeout' => 15,
            'connect_timeout' => 5,
        ];
    }
}
