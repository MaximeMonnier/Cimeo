<?php

namespace App\Domaines\Commun\AppelsExternes\Rne;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Les documents déposés d'une entreprise au RNE ; un SIREN que le RNE ignore rend un 404. L'INPI
 * omet `bilans` quand l'entreprise n'a aucun bilan déposé (`database/audit/mesure-comptes-inpi.txt`,
 * MI4 : 296 réponses sur 797 le portent) : la réponse se lit donc sans exiger ce champ.
 */
final class ListerDocuments extends Request
{
    /** Liste des bilans déposés en PDF, dont chaque élément porte `id`, `dateCloture` et `deleted`. */
    public const CHAMP_BILANS = 'bilans';

    protected Method $method = Method::GET;

    public function __construct(private readonly string $siren, private readonly string $jeton) {}

    public function resolveEndpoint(): string
    {
        return "/companies/{$this->siren}/attachments";
    }

    /**
     * @return array<string, string>
     */
    protected function defaultHeaders(): array
    {
        return ['Authorization' => "Bearer {$this->jeton}"];
    }
}
