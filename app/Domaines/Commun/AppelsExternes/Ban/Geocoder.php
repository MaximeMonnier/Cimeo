<?php

namespace App\Domaines\Commun\AppelsExternes\Ban;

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

    /** Code commune INSEE : deux chiffres (ou `2A`, `2B` pour la Corse), puis trois chiffres. */
    private const FORME_CODE_COMMUNE = '/^(\d{2}|2A|2B)\d{3}$/';

    private const FORME_CODE_POSTAL = '/^\d{5}$/';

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
        $adresse = trim($adresse);
        $longueur = mb_strlen($adresse);

        return $longueur >= 3
            && $longueur <= 200
            && preg_match('/^[\p{L}\p{N}]/u', $adresse) === 1
            && self::code($codeCommune, $codePostal) !== null;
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
        if ($codeCommune !== null && preg_match(self::FORME_CODE_COMMUNE, $codeCommune) === 1) {
            return ['citycode' => $codeCommune];
        }

        if ($codePostal !== null && preg_match(self::FORME_CODE_POSTAL, $codePostal) === 1) {
            return ['postcode' => $codePostal];
        }

        return null;
    }
}
