<?php

namespace App\Domaines\Comptes\Regles;

/**
 * La demande de lecture d'un bilan en PDF, une entrée d'un lot de l'API Batch (ADR-014) : le PDF
 * joint en document base64, la consigne, et le schéma JSON de la réponse (`output_config.format`),
 * que `MontantsLus` contrôle. Pas d'outil imposé : `tool_choice` `tool` ou `any` est refusé par le
 * modèle (`invalid_request_error`, tout le lot en erreur du 2026-12-02 au 2026-12-04, #611).
 */
final class DemandeLecture
{
    /** La réflexion du modèle compte dans ce plafond : il garde de la marge, seul l'usage est payé. */
    private const MAX_JETONS = 8192;

    /** Une lecture de montants, sans raisonnement long : moins de réflexion, donc moins de jetons. */
    private const EFFORT = 'low';

    private const CONSIGNE = <<<'TEXTE'
Tu lis le bilan d'une entreprise française déposé en PDF, parfois scanné. Rends ses montants en JSON, selon le schéma, sans rien d'autre.
- date_cloture : la date de clôture de l'exercice du bilan, au format AAAA-MM-JJ.
- unite : « euros » ou « milliers_euros », l'unité dans laquelle le document écrit ses montants (en-tête du tableau).
- chiffre_affaires : le chiffre d'affaires net de l'exercice.
- resultat_net : le résultat net de l'exercice, négatif pour une perte.
- total_bilan : le total de l'actif.
- capitaux_propres : le total des capitaux propres, négatif s'ils le sont.
Recopie chaque montant tel qu'il est écrit, sans le convertir, pour l'exercice qui vient d'être clos et non pour l'exercice précédent. Un montant que le document ne donne pas, ou que tu ne lis pas avec certitude, vaut null : ne le devine pas, ne le calcule pas. Un compte confidentiel ne porte pas le compte de résultat.
TEXTE;

    /**
     * @return array{custom_id: string, params: array<string, mixed>}
     */
    public static function pour(int $comptePdfId, string $pdfBase64): array
    {
        return [
            'custom_id' => (string) $comptePdfId,
            'params' => [
                'model' => config('services.anthropic.modele_bilans'),
                'max_tokens' => self::MAX_JETONS,
                'system' => self::CONSIGNE,
                'output_config' => [
                    'effort' => self::EFFORT,
                    'format' => ['type' => 'json_schema', 'schema' => self::schema()],
                ],
                'messages' => [[
                    'role' => 'user',
                    'content' => [
                        ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => $pdfBase64]],
                        ['type' => 'text', 'text' => 'Rends les montants de ce bilan.'],
                    ],
                ]],
            ],
        ];
    }

    /**
     * Les montants lus, décodés du premier bloc de texte du message d'un résultat réussi.
     *
     * @param  array<array-key, mixed>  $message  le champ `result.message` d'une ligne de résultats
     * @return array<array-key, mixed>|null null : aucun bloc de texte, ou un texte qui n'est pas un objet JSON
     */
    public static function lecture(array $message): ?array
    {
        $contenu = $message['content'] ?? null;

        foreach (is_array($contenu) ? $contenu : [] as $bloc) {
            if (is_array($bloc) && ($bloc['type'] ?? null) === 'text' && is_string($bloc['text'] ?? null)) {
                $lecture = json_decode($bloc['text'], true);

                return is_array($lecture) ? $lecture : null;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private static function schema(): array
    {
        $montant = ['anyOf' => [['type' => 'number'], ['type' => 'null']]];

        return [
            'type' => 'object',
            'properties' => [
                'date_cloture' => ['type' => 'string', 'description' => 'AAAA-MM-JJ'],
                'unite' => ['type' => 'string', 'enum' => ['euros', 'milliers_euros']],
                'chiffre_affaires' => $montant,
                'resultat_net' => $montant,
                'total_bilan' => $montant,
                'capitaux_propres' => $montant,
            ],
            'required' => ['date_cloture', 'unite', 'chiffre_affaires', 'resultat_net', 'total_bilan', 'capitaux_propres'],
            'additionalProperties' => false,
        ];
    }
}
