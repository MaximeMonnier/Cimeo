<?php

namespace App\Domaines\Commun\AppelsExternes\Bodacc;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Une page des annonces de procédure collective d'un SIREN.
 */
final class LireAnnoncesDuSiren extends Request
{
    public const LIGNES = 100;

    protected Method $method = Method::GET;

    public function __construct(
        private readonly string $siren,
        private readonly int $debut = 0,
    ) {}

    public function resolveEndpoint(): string
    {
        return '/records/1.0/search/';
    }

    /**
     * @return array<string, int|string>
     */
    protected function defaultQuery(): array
    {
        return [
            'dataset' => 'annonces-commerciales',
            'q' => "registre:{$this->siren}",
            'refine.familleavis' => 'collective',
            'rows' => self::LIGNES,
            'start' => $this->debut,
            'sort' => 'dateparution',
        ];
    }
}
