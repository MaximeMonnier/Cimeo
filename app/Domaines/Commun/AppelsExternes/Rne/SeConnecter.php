<?php

namespace App\Domaines\Commun\AppelsExternes\Rne;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;

/**
 * Connexion au RNE : rend le jeton de la session, valable 24 h.
 */
final class SeConnecter extends Request implements HasBody
{
    use HasJsonBody;

    public const CHAMP_ATTENDU = 'token';

    protected Method $method = Method::POST;

    public function resolveEndpoint(): string
    {
        return '/sso/login';
    }

    /**
     * @return array<string, string>
     */
    protected function defaultBody(): array
    {
        return [
            'username' => (string) config('services.inpi.username'),
            'password' => (string) config('services.inpi.password'),
        ];
    }
}
