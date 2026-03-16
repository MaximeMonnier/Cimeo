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
        protected string $postcode
    ) {}

    public function resolveEndpoint(): string
    {
        return '/search/';
    }

    protected function defaultQuery(): array
    {
        return [
            'q'        => $this->address,
            'postcode' => $this->postcode,
            'limit'    => 1,
        ];
    }
}
