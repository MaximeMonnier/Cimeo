<?php

namespace App\Domaines\Commun\AppelsExternes\Claude;

use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AcceptsJson;

/**
 * API des lots (Message Batches) de Claude, sans cache (ADR-014). La clé n'est lue que dans
 * `config('services.anthropic.key')`.
 */
final class ClaudeConnecteur extends Connector
{
    use AcceptsJson;

    public const SERVICE = 'claude';

    public const HOTE = 'api.anthropic.com';

    public function resolveBaseUrl(): string
    {
        return 'https://'.self::HOTE.'/v1';
    }

    /**
     * @return array<string, string>
     */
    protected function defaultHeaders(): array
    {
        return [
            'x-api-key' => (string) config('services.anthropic.key'),
            'anthropic-version' => '2023-06-01',
        ];
    }

    /**
     * Un lot de PDF encodés pèse des dizaines de mégaoctets : l'envoi a plus de temps que la lecture.
     *
     * @return array<string, int>
     */
    protected function defaultConfig(): array
    {
        return [
            'timeout' => 300,
            'connect_timeout' => 15,
        ];
    }
}
