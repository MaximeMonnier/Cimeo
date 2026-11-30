<?php

namespace App\Domaines\Commun\AppelsExternes\Ban;

use App\Domaines\Commun\Regles\CodesGeographiques;
use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Le meilleur point d'une adresse, cherché dans la commune si son code est valable, sinon dans le
 * code postal.
 */
final class Geocoder extends Request
{
    public const SERVICE = 'ban';

    public const CHAMP_ATTENDU = 'features';

    protected Method $method = Method::GET;

    public function __construct(
        private readonly string $adresse,
        private readonly ?string $codeCommune,
        private readonly ?string $codePostal,
    ) {}

    /**
     * La BAN refuse (400) une adresse de moins de 3 ou de plus de 200 caractères, ou qui ne
     * commence ni par une lettre ni par un chiffre, et un code commune ou postal mal formé : une
     * requête sans adresse valable ni code valable ne s'envoie pas.
     */
    public static function accepte(string $adresse, ?string $codeCommune, ?string $codePostal): bool
    {
        return self::texteAccepte($adresse) && self::code($codeCommune, $codePostal) !== null;
    }

    /**
     * Texte cherché que la BAN accepte : de 3 à 200 caractères, commençant par une lettre ou un chiffre.
     */
    public static function texteAccepte(string $texte): bool
    {
        $texte = trim($texte);
        $longueur = mb_strlen($texte);

        return $longueur >= 3 && $longueur <= 200 && preg_match('/^[\p{L}\p{N}]/u', $texte) === 1;
    }

    public function resolveEndpoint(): string
    {
        return '/search/';
    }

    /**
     * @return array<string, int|string>
     */
    protected function defaultQuery(): array
    {
        return ['q' => trim($this->adresse), 'limit' => 1] + (self::code($this->codeCommune, $this->codePostal) ?? []);
    }

    /**
     * @return array{citycode: string}|array{postcode: string}|null
     */
    private static function code(?string $codeCommune, ?string $codePostal): ?array
    {
        $commune = CodesGeographiques::codeCommune($codeCommune);

        if ($commune !== null) {
            return ['citycode' => $commune];
        }

        $postal = CodesGeographiques::codePostal($codePostal);

        return $postal !== null ? ['postcode' => $postal] : null;
    }
}
