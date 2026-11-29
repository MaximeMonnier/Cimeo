<?php

namespace App\Domaines\Commun\AppelsExternes\Claude;

use LogicException;
use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Les résultats d'un lot, à télécharger par `Porte::telecharger()` sur le `results_url` du lot :
 * un fichier JSONL, une ligne par demande, que la porte refuserait en `envoyer()` (ce n'est pas du
 * JSON). L'adresse vient d'une réponse de l'API et le connecteur porte la clé : seule une adresse
 * https de `api.anthropic.com` est admise, et aucune redirection n'est suivie, car Guzzle ne retire
 * que l'en-tête `Authorization` d'une redirection vers un autre hôte, non `x-api-key`.
 */
final class LireResultats extends Request
{
    /** Types servis pour un fichier JSONL, selon le serveur. */
    public const TYPES_ACCEPTES = ['application/binary', 'application/x-jsonl', 'application/jsonl', 'application/octet-stream'];

    public ?bool $allowBaseUrlOverride = true;

    protected Method $method = Method::GET;

    public function __construct(private readonly string $adresse)
    {
        if (! self::adresseAdmise($adresse)) {
            throw new LogicException("Adresse hors de api.anthropic.com : {$adresse}.");
        }
    }

    public static function adresseAdmise(string $adresse): bool
    {
        return parse_url($adresse, PHP_URL_SCHEME) === 'https'
            && parse_url($adresse, PHP_URL_HOST) === ClaudeConnecteur::HOTE
            && parse_url($adresse, PHP_URL_USER) === null;
    }

    public function resolveEndpoint(): string
    {
        return $this->adresse;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultConfig(): array
    {
        return [
            'timeout' => 120,
            'read_timeout' => 120,
            'allow_redirects' => false,
        ];
    }
}
