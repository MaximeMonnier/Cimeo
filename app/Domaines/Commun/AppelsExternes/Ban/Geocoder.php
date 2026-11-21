<?php

namespace App\Domaines\Commun\AppelsExternes\Ban;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Le meilleur point d'une adresse, cherché dans la commune si son code est connu, sinon dans le
 * code postal.
 */
final class Geocoder extends Request
{
    public const SERVICE = 'ban';

    public const CHAMP_ATTENDU = 'features';

    protected Method $method = Method::GET;

    /**
     * La BAN refuse (400) une adresse de moins de 3 ou de plus de 200 caractères, ou qui ne
     * commence ni par une lettre ni par un chiffre : elle ne s'envoie pas.
     */
    public static function accepte(string $adresse): bool
    {
        $longueur = mb_strlen(trim($adresse));

        return $longueur >= 3 && $longueur <= 200 && preg_match('/^[\p{L}\p{N}]/u', trim($adresse)) === 1;
    }

    public function __construct(
        private readonly string $adresse,
        private readonly ?string $codeCommune,
        private readonly ?string $codePostal,
    ) {}

    public function resolveEndpoint(): string
    {
        return '/search/';
    }

    /**
     * @return array<string, int|string>
     */
    protected function defaultQuery(): array
    {
        $requete = ['q' => trim($this->adresse), 'limit' => 1];

        if ($this->codeCommune !== null && $this->codeCommune !== '') {
            $requete['citycode'] = $this->codeCommune;
        } elseif ($this->codePostal !== null && $this->codePostal !== '') {
            $requete['postcode'] = $this->codePostal;
        }

        return $requete;
    }
}
