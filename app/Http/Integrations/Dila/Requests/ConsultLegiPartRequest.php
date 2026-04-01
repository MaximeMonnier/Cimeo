<?php

namespace App\Http\Integrations\Dila\Requests;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;

/**
 * Récupère le texte complet d'un texte législatif (code, loi…)
 *
 * POST /consult/legiPart
 * Exemple : textId = "LEGITEXT000038359719", date = 1561132975000 (timestamp ms)
 */
class ConsultLegiPartRequest extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    public function __construct(
        protected string $textId,
        protected int    $date
    ) {}

    public function resolveEndpoint(): string
    {
        return '/consult/legiPart';
    }

    public function defaultBody(): array
    {
        return [
            'date'   => $this->date,
            'textId' => $this->textId,
        ];
    }
}
