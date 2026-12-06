<?php

namespace App\Domaines\Presse\Regles;

/**
 * La demande d'analyse d'un article, une entrée d'un lot de l'API Batch (R75, ADR-017). Consigne,
 * champs et modèle sont ceux de l'ancien `ExtractMaEntitiesRequest`, plus les entreprises citées ;
 * la réponse se lit par `ResultatAnalyse`.
 */
final class DemandeAnalyse
{
    public const MODELE = 'claude-haiku-4-5-20251001';

    /** Caractères du résumé envoyés : le titre porte l'essentiel d'un flux. */
    private const RESUME_MAX = 300;

    private const MAX_JETONS = 800;

    private const CONSIGNE = <<<'TEXTE'
Tu analyses un article de presse économique française et tu en extrais les informations M&A.
Retourne UNIQUEMENT un objet JSON, sans texte explicatif ni balises markdown, avec exactement ces champs :
{
  "is_relevant": boolean,        // true si l'article mentionne une vraie opération M&A impliquant des entreprises nommées : acquisition, fusion, cession, rachat, prise de participation, reprise, OPA, OPE, apport d'actifs, levée de fonds (série A/B/C ou montant >1M€)
  "type_operation": string|null, // "acquisition"|"fusion"|"cession"|"rachat"|"prise_participation"|"reprise"|"levee_fonds"|null
  "montant_euros": integer|null, // montant en euros (entier), null si non mentionné ou flou
  "acheteur": string|null,       // nom complet de l'entreprise acheteuse ou investisseur, null si non mentionné
  "cible": string|null,          // nom complet de l'entreprise cible (celle acquise, cédée ou qui lève des fonds), null si non mentionné
  "ville": string|null,          // ville principale de la transaction, null si non mentionnée
  "secteur": string|null,        // secteur d'activité de la CIBLE : "tech", "industrie", "agroalimentaire", "retail", "santé", "finance", "immobilier", "énergie", "services", "médias", "btp"... null si indéterminé
  "is_pme": boolean,             // true si la cible est une PME/ETI française (<5000 salariés, non cotée CAC40/SBF120). true pour startups, PME régionales, ETI non cotées. false pour groupes cotés, fonds d'investissement
  "pays_acheteur": string|null,  // pays de l'acheteur : "France", "USA", "Allemagne", "UK", "Japon"... null si non mentionné ou ambigu
  "entreprises": string[]        // noms des entreprises citées dans l'article, tableau vide s'il n'y en a aucune
}
Règle : is_relevant = true si des entreprises NOMMÉES sont impliquées dans un transfert de propriété ou de capital. Un article d'analyse générale, sans nom d'entreprise précis, vaut false.
TEXTE;

    /**
     * @return array{custom_id: string, params: array<string, mixed>}
     */
    public static function pour(int $articleId, string $titre, ?string $resume): array
    {
        $article = json_encode(
            ['titre' => $titre, 'resume' => mb_substr((string) $resume, 0, self::RESUME_MAX)],
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );

        return [
            'custom_id' => (string) $articleId,
            'params' => [
                'model' => self::MODELE,
                'max_tokens' => self::MAX_JETONS,
                'system' => self::CONSIGNE,
                'messages' => [['role' => 'user', 'content' => "Article : {$article}"]],
            ],
        ];
    }
}
