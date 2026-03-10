<?php

namespace App\Http\Integrations\Inpi\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * GET /api/companies/{siren}
 * Retourne les données complètes d'une entreprise depuis le RNE (INPI).
 */
class GetCompanyRequest extends Request
{
    protected Method $method = Method::GET;

    public function __construct(private readonly string $siren)
    {
    }

    public function resolveEndpoint(): string
    {
        return "/api/companies/{$this->siren}";
    }
}
