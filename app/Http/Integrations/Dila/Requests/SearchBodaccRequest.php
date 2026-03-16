<?php

namespace App\Http\Integrations\Dila\Requests;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;

/**
 * Recherche les publications BODACC d'un SIREN via l'API DILA Legifrance
 *
 * POST /search
 * fond: BODACC — recherche dans le Bulletin Officiel des Annonces Civiles et Commerciales
 */
class SearchBodaccRequest extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    public function __construct(
        protected string $siren
    ) {}

    public function resolveEndpoint(): string
    {
        return '/search';
    }

    public function defaultBody(): array
    {
        return [
            'recherche' => [
                'champs' => [
                    [
                        'typeChamp' => 'ALL',
                        'valeur'    => $this->siren,
                    ],
                ],
                'pageNumber'     => 1,
                'pageSize'       => 10,
                'sort'           => 'PERTINENCE',
                'typePagination' => 'DEFAUT',
            ],
            'fond' => 'BODACC',
        ];
    }
}
