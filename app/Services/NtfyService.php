<?php

namespace App\Services;

use App\Http\Integrations\Ntfy\NtfyConnector;
use App\Http\Integrations\Ntfy\Requests\PublishMessageRequest;
use Illuminate\Support\Facades\Log;

/**
 * Envoi de notifications push via ntfy.
 *
 * Topic configuré via NTFY_TOPIC (.env). Si non configuré, l'envoi est ignoré
 * silencieusement (no-op + log) — le code reste inerte tant que NTFY_TOPIC est vide.
 */
class NtfyService
{
    private NtfyConnector $connector;

    public function __construct()
    {
        $this->connector = new NtfyConnector();
    }

    /**
     * @param  list<string>  $tags  Mots-clés ntfy convertis en emojis (ex: ['rotating_light'])
     */
    public function send(string $message, ?string $title = null, array $tags = []): bool
    {
        $topic = config('services.ntfy.topic');

        if (empty($topic)) {
            Log::warning('NtfyService: NTFY_TOPIC non configuré — notification ignorée.');
            return false;
        }

        try {
            $response = $this->connector->send(
                new PublishMessageRequest($topic, $message, $title, $tags)
            );

            if (! $response->successful()) {
                Log::warning('NtfyService: réponse non-OK', ['status' => $response->status()]);
            }

            return $response->successful();
        } catch (\Throwable $e) {
            Log::warning('NtfyService: échec envoi notification', ['error' => $e->getMessage()]);
            return false;
        }
    }
}
