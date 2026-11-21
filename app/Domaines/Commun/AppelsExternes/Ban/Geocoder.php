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

    /** Requête refusée par la BAN (adresse trop courte, trop longue, ou mal commencée) : adresse introuvable. */
    public const STATUTS_INTROUVABLE = [400];

    protected Method $method = Method::GET;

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
        $requete = ['q' => $this->adresse, 'limit' => 1];

        if ($this->codeCommune !== null && $this->codeCommune !== '') {
            $requete['citycode'] = $this->codeCommune;
        } elseif ($this->codePostal !== null && $this->codePostal !== '') {
            $requete['postcode'] = $this->codePostal;
        }

        return $requete;
    }
}
