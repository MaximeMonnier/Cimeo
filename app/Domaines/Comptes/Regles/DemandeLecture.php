<?php

namespace App\Domaines\Comptes\Regles;

/**
 * La demande de lecture d'un bilan en PDF, une entrée d'un lot de l'API Batch (ADR-014) : le PDF
 * joint en document base64, la consigne, et l'outil `montants_bilan`, que `tool_choice` impose et
 * que `MontantsLus` contrôle.
 */
final class DemandeLecture
{
    public const OUTIL = 'montants_bilan';

    private const MAX_JETONS = 1024;

    private const CONSIGNE = <<<'TEXTE'
Tu lis le bilan d'une entreprise française déposé en PDF, parfois scanné. Rends ses montants par l'outil, sans rien d'autre.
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
                'tools' => [self::outil()],
                'tool_choice' => ['type' => 'tool', 'name' => self::OUTIL],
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
     * L'entrée de l'outil dans le message d'un résultat réussi.
     *
     * @param  array<array-key, mixed>  $message  le champ `result.message` d'une ligne de résultats
     * @return array<array-key, mixed>|null null : le message ne porte pas l'appel de l'outil
     */
    public static function entreeDeLOutil(array $message): ?array
    {
        $contenu = $message['content'] ?? null;

        foreach (is_array($contenu) ? $contenu : [] as $bloc) {
            if (is_array($bloc) && ($bloc['type'] ?? null) === 'tool_use' && ($bloc['name'] ?? null) === self::OUTIL && is_array($bloc['input'] ?? null)) {
                return $bloc['input'];
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private static function outil(): array
    {
        $montant = ['type' => ['number', 'null']];

        return [
            'name' => self::OUTIL,
            'description' => 'Rend la date de clôture, l\'unité et les montants lus dans un bilan.',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'date_cloture' => ['type' => 'string', 'description' => 'AAAA-MM-JJ'],
                    'unite' => ['type' => 'string', 'enum' => ['euros', 'milliers_euros']],
                    'chiffre_affaires' => $montant,
                    'resultat_net' => $montant,
                    'total_bilan' => $montant,
                    'capitaux_propres' => $montant,
                ],
                'required' => ['date_cloture', 'unite'],
            ],
        ];
    }
}
