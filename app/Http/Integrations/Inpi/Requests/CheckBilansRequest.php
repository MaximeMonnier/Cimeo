<?php

namespace App\Http\Integrations\Inpi\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * GET /api/companies/{siren}/attachments
 * Vérifie la présence de bilans PDF dans les pièces jointes d'une entreprise.
 *
 * Note : /bilansSaisis retourne 403 avec ROLE_NIVEAU_1 — utiliser /attachments uniquement.
 */
class CheckBilansRequest extends Request
{
    protected Method $method = Method::GET;

    public function __construct(private readonly string $siren)
    {
    }

    public function resolveEndpoint(): string
    {
        return "/api/companies/{$this->siren}/attachments";
    }
}
