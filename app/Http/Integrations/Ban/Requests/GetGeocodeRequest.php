<?php

namespace App\Http\Integrations\Ban\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Géocode une adresse française via la BAN
 */
class GetGeocodeRequest extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        protected string $address,
        protected string $postcode = '',
        protected ?string $type = null,
        protected int $limit = 1,
    ) {}

    public function resolveEndpoint(): string
    {
        return '/search/';
    }

    protected function defaultQuery(): array
    {
        $query = [
            'q'     => $this->address,
            'limit' => $this->limit,
        ];

        // postcode/type omis si non fournis (ex. géocodage d'une commune sans code postal).
        if ($this->postcode !== '') {
            $query['postcode'] = $this->postcode;
        }
        if ($this->type !== null) {
            $query['type'] = $this->type;
        }

        return $query;
    }
}
