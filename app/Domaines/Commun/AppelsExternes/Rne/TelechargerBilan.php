<?php

namespace App\Domaines\Commun\AppelsExternes\Rne;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Le PDF d'un bilan déposé, à télécharger par `Porte::telecharger()`. L'identifiant vient d'une
 * réponse du RNE et entre dans l'adresse : seul un identifiant sûr est admis.
 */
final class TelechargerBilan extends Request
{
    public const TYPES_ACCEPTES = ['application/pdf'];

    private const IDENTIFIANT = '/^[A-Za-z0-9_-]{1,100}$/';

    protected Method $method = Method::GET;

    public function __construct(private readonly string $bilanId, private readonly string $jeton) {}

    public static function identifiantAdmis(string $bilanId): bool
    {
        return preg_match(self::IDENTIFIANT, $bilanId) === 1;
    }

    public function resolveEndpoint(): string
    {
        return "/bilans/{$this->bilanId}/download";
    }

    /**
     * Le connecteur demande du JSON : un PDF se demande comme tel.
     *
     * @return array<string, string>
     */
    protected function defaultHeaders(): array
    {
        return ['Authorization' => "Bearer {$this->jeton}", 'Accept' => 'application/pdf'];
    }

    /**
     * Corps lu en flux : `timeout` borne chaque attente, `read_timeout` coupe une lecture bloquée.
     *
     * @return array<string, int>
     */
    protected function defaultConfig(): array
    {
        return ['timeout' => 60, 'read_timeout' => 60];
    }
}
