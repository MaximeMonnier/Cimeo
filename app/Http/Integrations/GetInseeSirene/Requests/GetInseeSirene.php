<?php

namespace App\Http\Integrations\GetInseeSirene\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;

class GetInseeSirene extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        protected string $siren
    ) {
    }

    public function resolveEndpoint(): string
    {
        return '/siren/' . $this->siren;
    }
}
