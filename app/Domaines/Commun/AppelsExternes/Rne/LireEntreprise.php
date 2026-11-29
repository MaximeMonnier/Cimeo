<?php

namespace App\Domaines\Commun\AppelsExternes\Rne;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * La fiche d'une entreprise au RNE ; un SIREN que le RNE ignore rend un 404.
 */
final class LireEntreprise extends Request
{
    public const CHAMP_ATTENDU = 'formality.content';

    protected Method $method = Method::GET;

    public function __construct(private readonly string $siren, private readonly string $jeton) {}

    public function resolveEndpoint(): string
    {
        return "/companies/{$this->siren}";
    }

    /**
     * @return array<string, string>
     */
    protected function defaultHeaders(): array
    {
        return ['Authorization' => "Bearer {$this->jeton}"];
    }
}
