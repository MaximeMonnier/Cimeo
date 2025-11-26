<?php

namespace App\Http\Integrations\GetBodaccAnnouncements\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;
use App\Http\Integrations\BodaccConnector\Bodacc;

class GetBodaccAnnouncements extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        protected string $dataset,
        protected ?string $search = null
    ) {
    }

    public function resolveEndpoint(): string
    {
        return '/records/1.0/search/';
    }

    protected function defaultQuery(): array
    {
        return array_filter([
            'dataset' => $this->dataset,
            'q' => $this->search,
            'rows' => 50,
        ]);
    }
}
