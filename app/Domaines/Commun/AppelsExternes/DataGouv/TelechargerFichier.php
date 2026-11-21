<?php

namespace App\Domaines\Commun\AppelsExternes\DataGouv;

use GuzzleHttp\Exception\RequestException;
use LogicException;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;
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
     * Corps lu en flux, donc par le StreamHandler de Guzzle : `timeout` y borne chaque attente
     * (connexion, en-têtes), pas la durée totale ; `read_timeout` coupe une lecture bloquée. Un
     * serveur muet est ainsi coupé après une minute, et non une heure. Une redirection n'est
     * suivie que vers une adresse admise : l'adresse de départ seule ne prouve rien.
     *
     * @return array<string, mixed>
     */
    protected function defaultConfig(): array
    {
        return [
            'timeout' => 60,
            'read_timeout' => 60,
            'allow_redirects' => [
                'max' => 5,
                'protocols' => ['https'],
                'on_redirect' => self::controlerRedirection(...),
            ],
        ];
    }

    /**
     * Rendue avec la réponse de redirection, que la porte refuse comme tout statut non réussi.
     *
     * @throws RequestException redirection vers une adresse hors de data.gouv.fr : rien n'est lu
     */
    public static function controlerRedirection(RequestInterface $requete, ResponseInterface $reponse, UriInterface $adresse): void
    {
        if (! self::adresseAdmise((string) $adresse)) {
            throw new RequestException("Redirection hors de data.gouv.fr : {$adresse}.", $requete, $reponse);
        }
    }
}
