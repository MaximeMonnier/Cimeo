<?php

namespace App\Domaines\Commun\AppelsExternes\DataGouv;

use LogicException;
use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Téléchargement d'une ressource de data.gouv.fr, sur son adresse complète : seule une adresse
 * https de data.gouv.fr est admise, l'adresse venant d'une réponse de l'API.
 */
final class TelechargerFichier extends Request
{
    public ?bool $allowBaseUrlOverride = true;

    protected Method $method = Method::GET;

    public function __construct(private readonly string $adresse)
    {
        if (! self::adresseAdmise($adresse)) {
            throw new LogicException("Adresse hors de data.gouv.fr : {$adresse}.");
        }
    }

    public static function adresseAdmise(string $adresse): bool
    {
        $hote = parse_url($adresse, PHP_URL_HOST);

        return parse_url($adresse, PHP_URL_SCHEME) === 'https'
            && is_string($hote)
            && ($hote === 'data.gouv.fr' || str_ends_with($hote, '.data.gouv.fr'));
    }

    public function resolveEndpoint(): string
    {
        return $this->adresse;
    }

    /**
     * Corps lu en flux, donc par le StreamHandler de Guzzle : `timeout` y borne chaque attente,
     * pas la durée totale (qu'il borne sous cURL) ; `read_timeout` coupe une lecture bloquée ; le
     * `connect_timeout` du connecteur n'y est pas lu, la connexion attend au plus `timeout`.
     *
     * @return array<string, int>
     */
    protected function defaultConfig(): array
    {
        return [
            'timeout' => 3600,
            'read_timeout' => 60,
        ];
    }
}
