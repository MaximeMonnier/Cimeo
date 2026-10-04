<?php

namespace App\Http\Integrations\Claude;

use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AcceptsJson;

/**
 * Connecteur Saloon pour l'API Anthropic (Claude).
 *
 * Utilisé par MaNewsExtractor pour l'extraction d'entités M&A depuis les articles de presse.
 * Auth : clé API statique via header `x-api-key`.
 * Documentation : https://docs.anthropic.com/en/api/messages
 */
class ClaudeConnector extends Connector
{
    use AcceptsJson;

    public function resolveBaseUrl(): string
    {
        return 'https://api.anthropic.com';
    }

    protected function defaultHeaders(): array
    {
        return [
            'x-api-key'         => config('services.anthropic.key'),
            'anthropic-version' => '2023-06-01',
            'Content-Type'      => 'application/json',
            'Accept'            => 'application/json',
        ];
    }

    // OBLIGATOIRE : sans timeout, Guzzle attend indéfiniment.
    protected function defaultConfig(): array
    {
        return [
            'timeout'         => 60,
            'connect_timeout' => 10,
        ];
    }
}
