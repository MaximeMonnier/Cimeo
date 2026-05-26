<?php

namespace App\Http\Integrations\Claude\Requests;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;

/**
 * Requête d'extraction d'entités M&A depuis des articles de presse.
 *
 * Envoie un batch d'articles (titre + résumé) à Claude Haiku et récupère
 * un tableau JSON structuré avec les informations M&A extraites.
 *
 * Coût estimé : ~0.001€/article (Haiku 4.5 — ~1500 tokens input + 300 output par batch de 10)
 */
class ExtractMaEntitiesRequest extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    /**
     * @param  array<array{titre: string, resume: string}>  $articles  Batch d'articles à analyser
     */
    public function __construct(private readonly array $articles) {}

    public function resolveEndpoint(): string
    {
        return '/v1/messages';
    }

    protected function defaultBody(): array
    {
        $articlesJson = json_encode($this->articles, JSON_UNESCAPED_UNICODE);

        return [
            'model'      => 'claude-haiku-4-5-20251001',
            'max_tokens' => 1300,
            'messages'   => [
                [
                    'role'    => 'user',
                    'content' => <<<PROMPT
Analyse ces articles de presse économique française et extrait les informations M&A pour chacun.
Retourne un tableau JSON avec un objet par article, dans le même ordre que l'entrée.

Articles : {$articlesJson}

Pour chaque article, retourne exactement :
{
  "is_relevant": boolean,        // true si l'article mentionne une vraie opération M&A impliquant des entreprises nommées : acquisition, fusion, cession, rachat, prise de participation, reprise, OPA, OPE, apport d'actifs, levée de fonds (série A/B/C ou montant >1M€)
  "type_operation": string|null, // "acquisition"|"fusion"|"cession"|"rachat"|"prise_participation"|"reprise"|"levee_fonds"|null
  "montant_euros": integer|null, // montant en euros (entier), null si non mentionné ou flou
  "acheteur": string|null,       // nom complet de l'entreprise acheteuse ou investisseur, null si non mentionné
  "cible": string|null,          // nom complet de l'entreprise cible (celle acquise, cédée ou qui lève des fonds), null si non mentionné
  "ville": string|null,          // ville principale de la transaction, null si non mentionnée
  "secteur": string|null,        // secteur d'activité de la CIBLE : "tech", "industrie", "agroalimentaire", "retail", "santé", "finance", "immobilier", "énergie", "services", "médias", "btp"... null si indéterminé
  "is_pme": boolean,             // true si la cible est une PME/ETI française (<5000 salariés, non cotée CAC40/SBF120). true pour startups, PME régionales, ETI non cotées. false pour groupes cotés, fonds d'investissement
  "pays_acheteur": string|null   // pays de l'acheteur : "France", "USA", "Allemagne", "UK", "Japon"... null si non mentionné ou ambigu
}

Règle : is_relevant = true si des entreprises NOMMÉES sont impliquées dans un transfert de propriété ou de capital. Articles d'analyse générale sans noms d'entreprises spécifiques = false.
Retourne UNIQUEMENT le tableau JSON, sans texte explicatif ni balises markdown.
PROMPT,
                ],
            ],
        ];
    }
}
