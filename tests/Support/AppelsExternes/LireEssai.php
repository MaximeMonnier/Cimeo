<?php

namespace Tests\Support\AppelsExternes;

use Saloon\Enums\Method;
use Saloon\Http\Request;

class LireEssai extends Request
{
    protected Method $method = Method::GET;

    public function resolveEndpoint(): string
    {
        return '/lire';
    }
}
