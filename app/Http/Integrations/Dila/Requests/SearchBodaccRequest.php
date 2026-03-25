<?php

namespace App\Http\Integrations\Dila\Requests;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;

/**
 * Recherche les publications officielles d'un SIREN dans le Journal Officiel via l'API DILA Legifrance
 *
 * POST /search
 * fond: JORF — Journal Officiel de la République Française
 * (BODACC n'est pas un fond valide sur le endpoint /search — les décisions de procédure
 *  collective sont publiées au JORF via les jugements des tribunaux de commerce)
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
            'fond' => 'JORF',
            'recherche' => [
                'champs' => [
                    [
                        'typeChamp' => 'ALL',
                        'criteres'  => [
                            [
                                'typeRecherche' => 'EXACTE',
                                'valeur'        => $this->siren,
                                'operateur'     => 'ET',
                            ],
                        ],
                        'operateur' => 'ET',
                    ],
                ],
                'pageNumber'     => 1,
                'pageSize'       => 10,
                'operateur'      => 'ET',
                'sort'           => 'PERTINENCE',
                'typePagination' => 'DEFAUT',
            ],
        ];
    }
}
