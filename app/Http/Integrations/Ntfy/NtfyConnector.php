<?php

namespace App\Http\Integrations\Ntfy;

use Saloon\Http\Connector;

/**
 * Connecteur ntfy (https://ntfy.sh ou instance auto-hébergée)
 *
 * Service de notifications push gratuit et open-source. Publier = un POST sur
 * l'URL d'un topic. L'URL de base vient de config('services.ntfy.url').
 *
 * Pas d'authentification par défaut (topic public au nom aléatoire). Pour une
 * instance auto-hébergée avec auth, ajouter un header Authorization ici.
 */
class NtfyConnector extends Connector
{
    public function resolveBaseUrl(): string
    {
        return rtrim((string) config('services.ntfy.url', 'https://ntfy.sh'), '/');
    }

    protected function defaultConfig(): array
    {
        return [
            'timeout'         => 15,
            'connect_timeout' => 5,
        ];
    }
}
