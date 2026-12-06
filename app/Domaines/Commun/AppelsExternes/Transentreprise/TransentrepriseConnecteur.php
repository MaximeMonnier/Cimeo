<?php

namespace App\Domaines\Commun\AppelsExternes\Transentreprise;

use Saloon\Http\Connector;

/**
 * Pages publiques des offres de Transentreprise (CCI), sans cache : une offre retirée doit se voir
 * au contrôle suivant. Usage personnel de l'utilisateur (CGU du flux, décision du 2026-12-02).
 */
final class TransentrepriseConnecteur extends Connector
{
    public const BASE = 'https://www.transentreprise.com';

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
            'Accept' => 'text/html',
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
