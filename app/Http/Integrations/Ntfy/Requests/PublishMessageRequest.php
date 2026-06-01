<?php

namespace App\Http\Integrations\Ntfy\Requests;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasStringBody;

/**
 * Publie un message sur un topic ntfy : POST /{topic} avec le message en corps brut.
 *
 * Le titre passe par le header `Title` (ASCII uniquement — les en-têtes HTTP ne
 * supportent pas l'unicode ; emojis/accents vont dans le corps). Les `Tags` sont
 * des mots-clés ntfy convertis en emojis (ex: "rotating_light" → 🚨).
 *
 * @see https://docs.ntfy.sh/publish/
 */
class PublishMessageRequest extends Request implements HasBody
{
    use HasStringBody;

    protected Method $method = Method::POST;

    /**
     * @param  list<string>  $tags
     */
    public function __construct(
        private readonly string $topic,
        private readonly string $message,
        private readonly ?string $title = null,
        private readonly array $tags = [],
    ) {}

    public function resolveEndpoint(): string
    {
        return '/' . ltrim($this->topic, '/');
    }

    protected function defaultHeaders(): array
    {
        $headers = [];

        if ($this->title !== null && $this->title !== '') {
            $headers['Title'] = $this->title;
        }

        if ($this->tags !== []) {
            $headers['Tags'] = implode(',', $this->tags);
        }

        return $headers;
    }

    protected function defaultBody(): string
    {
        return $this->message;
    }
}
