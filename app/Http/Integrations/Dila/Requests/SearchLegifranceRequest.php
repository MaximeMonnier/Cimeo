<?php

namespace App\Http\Integrations\Dila\Requests;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;

/**
 * Requête de recherche générique dans le moteur Légifrance (PISTE)
 *
 * POST /search
 * Utilisée par toutes les méthodes de recherche : codes, lois, conventions, jurisprudence, BODACC…
 *
 * Fonds supportés : CODE_ETAT, CODE_DATE, LODA_ETAT, KALI, JURI, BODACC, JORF, CETAT, etc.
 */
class SearchLegifranceRequest extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    public function __construct(
        protected string $fond,
        protected array  $recherche
    ) {}

    public function resolveEndpoint(): string
    {
        return '/search';
    }

    public function defaultBody(): array
    {
        return [
            'fond'      => $this->fond,
            'recherche' => array_merge([
                'pageNumber'     => 1,
                'pageSize'       => 10,
                'operateur'      => 'ET',
                'sort'           => 'PERTINENCE',
                'typePagination' => 'DEFAUT',
            ], $this->recherche),
        ];
    }
}
