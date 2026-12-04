<?php

namespace App\Domaines\Commun\AppelsExternes\Actify;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Une page d'Actify, par son chemin (plan de site ou fiche).
 */
final class LirePageActify extends Request
{
    protected Method $method = Method::GET;

    public function __construct(private readonly string $chemin) {}

    public function resolveEndpoint(): string
    {
        return $this->chemin;
    }
}
