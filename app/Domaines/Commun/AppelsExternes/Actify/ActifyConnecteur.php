<?php

namespace App\Domaines\Commun\AppelsExternes\Actify;

use Saloon\Http\Connector;

/**
 * Pages publiques d'Actify, le portail des administrateurs et mandataires judiciaires (CNAJMJ),
 * sans cache : une fiche modifiée doit être relue pour de bon.
 */
final class ActifyConnecteur extends Connector
{
    public const BASE = 'https://actify.fr';

    public function resolveBaseUrl(): string
    {
        return self::BASE;
    }

    /**
     * @return array<string, string>
     */
    protected function defaultHeaders(): array
    {
        return [
            'Accept' => 'text/html,application/xml,text/xml',
            'User-Agent' => 'Mozilla/5.0 (compatible; Cimeo/1.0)',
        ];
    }

    /**
     * @return array<string, int>
     */
    protected function defaultConfig(): array
    {
        return [
            'timeout' => 30,
            'connect_timeout' => 15,
        ];
    }
}
