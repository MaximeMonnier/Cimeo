<?php

namespace App\Services\MaNews;

use App\Http\Integrations\Claude\ClaudeConnector;
use App\Http\Integrations\Claude\Requests\ExtractMaEntitiesRequest;
use Illuminate\Support\Facades\Log;

/**
 * Wrapper Claude Haiku pour l'extraction d'entités M&A depuis des articles de presse.
 *
 * Traite les articles par batches de 10 pour limiter le nombre d'appels API
 * tout en restant dans des fenêtres de tokens raisonnables.
 *
 * Coût estimé : ~0.001€/article → ~1.50€/mois pour 100 articles/jour.
 * Rate limit : 500ms entre les batches (anti-429).
 */
class MaNewsExtractor
{
    private const BATCH_SIZE = 10;

    public function __construct(private readonly ClaudeConnector $connector) {}

    /**
     * Extrait les entités M&A d'un ensemble d'articles par batches de 10.
     *
     * @param  array<array{titre: string, resume: string}>  $articles
     * @return array<array{is_relevant: bool, type_operation: string|null, montant_euros: int|null, acheteur: string|null, cible: string|null, ville: string|null}>
     */
    public function extractBatch(array $articles): array
    {
        if (empty($articles)) {
            return [];
        }

        $results = [];
        $chunks  = array_chunk($articles, self::BATCH_SIZE);

        foreach ($chunks as $chunkIndex => $chunk) {
            try {
                $response = $this->connector->send(new ExtractMaEntitiesRequest($chunk));

                if (! $response->successful()) {
                    Log::warning('[MaNewsExtractor] Réponse Claude non-OK', [
                        'status'     => $response->status(),
                        'batch'      => $chunkIndex + 1,
                        'total'      => count($chunks),
                    ]);
                    // Remplir le batch avec des réponses neutres pour ne pas désynchroniser les index
                    $results = array_merge($results, $this->neutralResults(count($chunk)));
                    continue;
                }

                $text = $response->json('content.0.text') ?? '';

                // Claude entoure parfois le JSON de balises markdown (```json ... ```)
                // Nettoyer avant de parser pour éviter json_decode null
                $text = trim($text);
                if (str_starts_with($text, '```')) {
                    $text = (string) preg_replace('/^```[\w]*\n?/', '', $text);
                    $text = (string) preg_replace('/\n?```$/', '', trim($text));
                }

                $parsed = json_decode($text, true);

                // Logguer la consommation de tokens
                $inputTokens  = $response->json('usage.input_tokens', 0);
                $outputTokens = $response->json('usage.output_tokens', 0);
                Log::info('[MaNewsExtractor] Batch traité', [
                    'batch'          => $chunkIndex + 1,
                    'articles'       => count($chunk),
                    'input_tokens'   => $inputTokens,
                    'output_tokens'  => $outputTokens,
                ]);

                if (! is_array($parsed)) {
                    Log::warning('[MaNewsExtractor] JSON invalide reçu de Claude', [
                        'raw'   => substr($text, 0, 500),
                        'batch' => $chunkIndex + 1,
                    ]);
                    $results = array_merge($results, $this->neutralResults(count($chunk)));
                    continue;
                }

                // Normaliser chaque résultat et borner à la taille du chunk pour garder l'alignement
                $boundedParsed = array_slice($parsed, 0, count($chunk));
                foreach ($boundedParsed as $item) {
                    $results[] = $this->normalizeItem($item);
                }

                // Compenser si Claude a renvoyé moins d'éléments que prévu
                $diff = count($chunk) - count($boundedParsed);
                if ($diff > 0) {
                    $results = array_merge($results, $this->neutralResults($diff));
                }

            } catch (\Exception $e) {
                Log::error('[MaNewsExtractor] Erreur lors du batch', [
                    'batch'   => $chunkIndex + 1,
                    'message' => $e->getMessage(),
                ]);
                $results = array_merge($results, $this->neutralResults(count($chunk)));
            }

            // Rate limit : 500ms entre les batches
            if ($chunkIndex < count($chunks) - 1) {
                usleep(500_000);
            }
        }

        return $results;
    }

    /**
     * Normalise un item de résultat Claude vers le format attendu.
     */
    private function normalizeItem(mixed $item): array
    {
        if (! is_array($item)) {
            return $this->neutralResults(1)[0];
        }

        return [
            'is_relevant'    => (bool) ($item['is_relevant'] ?? false),
            'type_operation' => $this->normalizeTypeOperation($item['type_operation'] ?? null),
            'montant_euros'  => isset($item['montant_euros']) ? (int) $item['montant_euros'] : null,
            'acheteur'       => ! empty($item['acheteur']) ? (string) $item['acheteur'] : null,
            'cible'          => ! empty($item['cible']) ? (string) $item['cible'] : null,
            'ville'          => ! empty($item['ville']) ? (string) $item['ville'] : null,
            'secteur'        => ! empty($item['secteur'])
                ? mb_substr(trim((string) $item['secteur']), 0, 100) : null,
            'is_pme'         => isset($item['is_pme']) ? (bool) $item['is_pme'] : null,
            'pays_acheteur'  => ! empty($item['pays_acheteur'])
                ? mb_substr(trim((string) $item['pays_acheteur']), 0, 50) : null,
        ];
    }

    /**
     * Valide et normalise le type d'opération.
     */
    private function normalizeTypeOperation(mixed $type): ?string
    {
        $validTypes = ['acquisition', 'fusion', 'cession', 'rachat', 'prise_participation', 'reprise', 'levee_fonds'];

        if (! is_string($type) || ! in_array($type, $validTypes, true)) {
            return null;
        }

        return $type;
    }

    /**
     * Retourne N résultats neutres (pour compenser une erreur de batch).
     *
     * @return array<array{is_relevant: bool, type_operation: null, montant_euros: null, acheteur: null, cible: null, ville: null, secteur: null, is_pme: null, pays_acheteur: null}>
     */
    private function neutralResults(int $count): array
    {
        return array_fill(0, $count, [
            'is_relevant'    => false,
            'type_operation' => null,
            'montant_euros'  => null,
            'acheteur'       => null,
            'cible'          => null,
            'ville'          => null,
            'secteur'        => null,
            'is_pme'         => null,
            'pays_acheteur'  => null,
        ]);
    }
}
