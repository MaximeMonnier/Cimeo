<?php

namespace App\Domaines\Commun\AppelsExternes\Claude;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * L'état d'un lot : `GET /messages/batches/{id}`. `processing_status` vaut `in_progress`,
 * `canceling` ou `ended` ; `results_url` n'est rempli qu'une fois le lot terminé.
 */
final class LireLot extends Request
{
    public const CHAMP_ATTENDU = 'processing_status';

    private const IDENTIFIANT = '/^[A-Za-z0-9_-]{1,100}$/';

    protected Method $method = Method::GET;

    public function __construct(private readonly string $lotId) {}

    public static function identifiantAdmis(string $lotId): bool
    {
        return preg_match(self::IDENTIFIANT, $lotId) === 1;
    }

    public function resolveEndpoint(): string
    {
        return "/messages/batches/{$this->lotId}";
    }
}
