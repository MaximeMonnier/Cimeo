<?php

namespace App\Domaines\Commun\AppelsExternes\Economie;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Export CSV du jeu des ratios, à télécharger par `Porte::telecharger()` : seuls les champs que
 * lit le code réécrit sont demandés, séparés par `;`, sans marque d'ordre des octets.
 */
final class TelechargerJeu extends Request
{
    /** Types servis pour l'export : le second par un serveur qui ne reconnaît pas le CSV. */
    public const TYPES_ACCEPTES = ['text/csv', 'application/octet-stream'];

    public const SEPARATEUR = ';';

    protected Method $method = Method::GET;

    /**
     * @param  list<string>  $champs
     */
    public function __construct(private readonly array $champs) {}

    public function resolveEndpoint(): string
    {
        return '/catalog/datasets/'.EconomieConnecteur::JEU.'/exports/csv';
    }

    /**
     * Le corps est lu en flux par le StreamHandler de Guzzle : `timeout` y borne chaque attente,
     * `read_timeout` coupe une lecture bloquée.
     *
     * @return array<string, mixed>
     */
    protected function defaultConfig(): array
    {
        return [
            'timeout' => 60,
            'read_timeout' => 60,
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function defaultQuery(): array
    {
        return [
            'select' => implode(',', $this->champs),
            'delimiter' => self::SEPARATEUR,
            'with_bom' => 'false',
        ];
    }
}
