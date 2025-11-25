<?php

namespace App\Http\Integrations\GetBodaccAnnouncements\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;
use App\Http\Integrations\BodaccConnector\Bodacc;

class GetBodaccAnnouncements extends Request
{

    protected Method $method = Method::GET;


    public function resolveConnector(): Bodacc
    {
        return new Bodacc;
    }

    public function __construct(
        private ?string $siren = null,
        private int $limit = 20
    ) {
    }

    public function resolveEndpoint(): string
    {
        return '/annonces';
    }

    protected function defaultQuery(): array
    {
        return [
            'siren' => $this->siren,
            'limit' => $this->limit,
        ];
    }
}
