<?php

namespace App\Domaines\Commun\AppelsExternes\Claude;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;

/**
 * Crée un lot de demandes : `POST /messages/batches`, qui rend le lot avec son `id`.
 */
final class CreerLot extends Request implements HasBody
{
    use HasJsonBody;

    public const CHAMP_ATTENDU = 'id';

    protected Method $method = Method::POST;

    /**
     * @param  non-empty-list<array{custom_id: string, params: array<string, mixed>}>  $demandes
     */
    public function __construct(private readonly array $demandes) {}

    public function resolveEndpoint(): string
    {
        return '/messages/batches';
    }

    /**
     * @return array{requests: non-empty-list<array{custom_id: string, params: array<string, mixed>}>}
     */
    protected function defaultBody(): array
    {
        return ['requests' => $this->demandes];
    }
}
