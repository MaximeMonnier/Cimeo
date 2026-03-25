<?php

namespace App\Http\Integrations\Dila\Requests;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;

/**
 * Récupère le texte complet d'un article Légifrance par son identifiant LEGI
 *
 * POST /consult/getArticle
 * Exemple d'id : "LEGIARTI000006307920"
 */
class ConsultArticleRequest extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    public function __construct(
        protected string $articleId
    ) {}

    public function resolveEndpoint(): string
    {
        return '/consult/getArticle';
    }

    public function defaultBody(): array
    {
        return [
            'id' => $this->articleId,
        ];
    }
}
