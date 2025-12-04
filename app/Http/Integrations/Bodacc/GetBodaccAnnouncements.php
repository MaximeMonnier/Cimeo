<?php

namespace App\Http\Integrations\Bodacc;

use Saloon\Enums\Method;
use Saloon\Http\Request;

class GetBodaccAnnouncements extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        protected string $dataset,
        protected ?string $search = null,
        protected int $rows = 50,
        protected int $start = 0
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
            'rows' => $this->rows,
            'start' => $this->start,
        ], fn($value) => $value !== null);
    }
}
