<?php

namespace App\Domaines\Commun\AppelsExternes\Flux;

use Saloon\Http\Connector;

/**
 * Flux RSS et Atom de la presse et des annonces, sans cache : un flux relu doit montrer ses
 * entrées du moment. Chaque flux a son serveur : l'adresse complète vient de la requête.
 */
final class FluxConnecteur extends Connector
{
    public function resolveBaseUrl(): string
    {
        return '';
    }

    /**
     * @return array<string, string>
     */
    protected function defaultHeaders(): array
    {
        return [
            'Accept' => 'application/rss+xml, application/atom+xml, application/xml, text/xml',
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
