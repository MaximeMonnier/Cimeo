<?php

namespace App\Domaines\Commun\AppelsExternes\Insee;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Un établissement par son SIRET, avec son adresse.
 */
final class LireEtablissement extends Request
{
    public const CHAMP_ATTENDU = 'etablissement.siret';

    protected Method $method = Method::GET;

    public function __construct(private readonly string $siret) {}

    public function resolveEndpoint(): string
    {
        return "/siret/{$this->siret}";
    }
}
