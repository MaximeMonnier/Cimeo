<?php

namespace App\Domaines\Commun\AppelsExternes\Insee;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * L'unité légale d'un SIREN, avec ses périodes, la plus récente d'abord.
 */
final class LireUniteLegale extends Request
{
    public const CHAMP_ATTENDU = 'uniteLegale.siren';

    protected Method $method = Method::GET;

    public function __construct(private readonly string $siren) {}

    public function resolveEndpoint(): string
    {
        return "/siren/{$this->siren}";
    }
}
