<?php

namespace App\Services;

use App\Http\Integrations\Dila\DilaConnector;
use App\Http\Integrations\Dila\Requests\SearchBodaccRequest;
use App\Models\Company;
use App\Models\DifficultyReason;
use App\Services\Traits\HandlesNetworkErrors;
use App\Services\Traits\LogsEnrichment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Service d'enrichissement des raisons de difficultés via l'API DILA Legifrance (PISTE)
 *
 * Appelle le moteur de recherche Legifrance (fond BODACC) pour récupérer
 * les publications officielles d'une entreprise, puis en extrait les raisons
 * de difficulté par détection de mots-clés.
 *
 * Auth : OAuth2 client_credentials (DILA_CLIENT_ID / DILA_CLIENT_SECRET)
 * Rate : 500ms entre requêtes recommandé en batch
 */
class LegifranceService
{
    use HandlesNetworkErrors;
    use LogsEnrichment;

    protected DilaConnector $connector;

    /**
     * Mots-clés pour la détection des raisons de difficulté.
     *
     * Structure : reason → [exact => [...], partial => [...]]
     * - exact   : correspondance de phrase complète → confidence 0.95
     * - partial : présence du mot/expression        → confidence 0.75
     */
    private const DIFFICULTY_KEYWORDS = [
        'insolvency' => [
            'exact' => [
                'cessation des paiements',
                'état de cessation des paiements',
                'cessation de paiements',
            ],
            'partial' => [
                'insolvabilité',
                'insolvable',
            ],
        ],
        'liquidity_crisis' => [
            'exact' => [
                'difficultés de trésorerie',
                'tensions de trésorerie',
                'crise de liquidité',
                'difficultés financières graves',
            ],
            'partial' => [
                'trésorerie insuffisante',
                'liquidités insuffisantes',
                'besoin en fonds de roulement',
            ],
        ],
        'debt_burden' => [
            'exact' => [
                'passif exigible',
                'passif excède l\'actif',
                'dettes exigibles',
                'endettement excessif',
                'surendettement',
            ],
            'partial' => [
                'endettement',
                'passif supérieur',
            ],
        ],
        'operational_failure' => [
            'exact' => [
                'exploitation déficitaire',
                'perte d\'exploitation',
                'résultat déficitaire',
                'pertes d\'exploitation',
            ],
            'partial' => [
                'déficit d\'exploitation',
                'activité déficitaire',
                'activité insuffisante',
            ],
        ],
        'market_loss' => [
            'exact' => [
                'perte de marchés',
                'perte de clients',
                'baisse du chiffre d\'affaires',
                'chiffre d\'affaires en baisse',
            ],
            'partial' => [
                'perte de marché',
                'contraction du marché',
            ],
        ],
        'fraud' => [
            'exact' => [
                'abus de biens sociaux',
                'détournement de fonds',
                'malversation',
                'abus de confiance',
            ],
            'partial' => [
                'fraude',
                'détournement',
                'escroquerie',
            ],
        ],
    ];

    public function __construct()
    {
        $this->connector = new DilaConnector();
    }

    protected function getEnrichmentSourceType(): string
    {
        return 'legifrance';
    }

    /**
     * Enrichit une entreprise via l'API DILA Legifrance.
     *
     * - Sur 401 (token expiré)  : invalide le cache et réessaie une fois
     * - Sur 429 / 503           : log + retourne false sans exception
     * - Sur erreur réseau       : log + retourne false sans exception
     */
    public function enrichCompany(Company $company, int $maxRetries = 2): bool
    {
        $startTime = microtime(true);

        if (empty($company->siren) || strlen($company->siren) !== 9) {
            $this->logEnrichment($company, 'failed', 0, 0, 0, 'SIREN invalide ou manquant', $startTime);
            return false;
        }

        if (empty(config('services.dila.client_id'))) {
            $this->logEnrichment($company, 'failed', 0, 0, 0, 'DILA_CLIENT_ID non configuré', $startTime);
            return false;
        }

        $tokenInvalidated = false;

        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            try {
                $request  = new SearchBodaccRequest($company->siren);
                $response = $this->connector->send($request);

                // Token expiré : invalider le cache et réessayer une seule fois
                if ($response->status() === 401 && !$tokenInvalidated) {
                    $this->connector->invalidateToken();
                    $tokenInvalidated = true;
                    continue;
                }

                // Rate limit ou service indisponible : log + abandon immédiat
                if ($response->status() === 429 || $response->status() === 503) {
                    $this->logEnrichment(
                        $company, 'failed', 0, 0, 0,
                        "API DILA indisponible (HTTP {$response->status()})",
                        $startTime
                    );
                    return false;
                }

                if (!$response->successful()) {
                    $this->logEnrichment(
                        $company, 'failed', 0, 0, 0,
                        "API error: {$response->status()}",
                        $startTime
                    );
                    return false;
                }

                $data = $response->json();

                // Aucun résultat BODACC : pas une erreur, juste rien à extraire
                if (empty($data['results'])) {
                    $this->logEnrichment(
                        $company, 'partial', 0, 0, 0,
                        "Aucune publication BODACC pour {$company->siren}",
                        $startTime
                    );
                    return true;
                }

                $fullText = $this->extractTextFromResults($data['results']);
                $reasons  = $this->extractReasonsFromText($fullText);

                $added   = 0;
                $updated = 0;

                foreach ($reasons as $reasonData) {
                    $exists = DifficultyReason::where('company_id', $company->id)
                        ->where('reason', $reasonData['reason'])
                        ->exists();

                    DifficultyReason::updateOrCreate(
                        [
                            'company_id' => $company->id,
                            'reason'     => $reasonData['reason'],
                        ],
                        [
                            'confidence'     => $reasonData['confidence'],
                            'source_type'    => 'dila',
                            'source_excerpt' => $reasonData['excerpt'],
                            'detected_date'  => now()->format('Y-m-d'),
                        ]
                    );

                    $exists ? $updated++ : $added++;
                }

                $this->logEnrichment($company, 'success', $added, $updated, 0, null, $startTime);

                return true;

            } catch (\Exception $e) {
                if ($this->isNetworkError($e) && $attempt < $maxRetries) {
                    Log::warning("DILA API network error for {$company->siren}, retrying ({$attempt}/{$maxRetries})", [
                        'error' => $e->getMessage(),
                    ]);
                    usleep(1000000); // 1s avant retry réseau
                    continue;
                }

                Log::error("Legifrance enrichment failed for {$company->siren}", [
                    'error' => $e->getMessage(),
                ]);

                $this->logEnrichment($company, 'failed', 0, 0, 0, $e->getMessage(), $startTime);
                return false;
            }
        }

        $this->logEnrichment($company, 'failed', 0, 0, 0, 'Max retries exceeded', $startTime);
        return false;
    }

    /**
     * Enrichit un batch d'entreprises (is_target, non encore enrichies via legifrance).
     *
     * @return array{total: int, success: int, failed: int}
     */
    public function enrichCompanies(int $limit = 200): array
    {
        $stats   = ['total' => 0, 'success' => 0, 'failed' => 0];
        $counter = 0;

        Company::query()
            ->where('is_target', true)
            ->whereNotNull('siren')
            ->where('siren', '!=', '')
            ->whereDoesntHave('enrichmentLogs', function ($q) {
                $q->where('source_type', 'legifrance')
                  ->where('status', 'success');
            })
            ->limit($limit)
            ->chunk(100, function ($companies) use (&$stats, &$counter) {
                DB::reconnect();

                foreach ($companies as $company) {
                    $stats['total']++;
                    $counter++;

                    if ($this->enrichCompany($company)) {
                        $stats['success']++;
                    } else {
                        $stats['failed']++;
                    }

                    usleep(500000); // 500ms entre requêtes
                }
            });

        return $stats;
    }

    /**
     * Concatène le texte extractible des résultats de recherche DILA.
     */
    protected function extractTextFromResults(array $results): string
    {
        $parts = [];

        foreach ($results as $result) {
            if (!empty($result['text'])) {
                $parts[] = $result['text'];
            }

            if (!empty($result['titres'])) {
                foreach ($result['titres'] as $titre) {
                    if (is_string($titre)) {
                        $parts[] = $titre;
                    } elseif (isset($titre['titre'])) {
                        $parts[] = $titre['titre'];
                    }
                }
            }

            if (!empty($result['listeSections'])) {
                foreach ($result['listeSections'] as $section) {
                    if (!empty($section['articles'])) {
                        foreach ($section['articles'] as $article) {
                            if (!empty($article['content'])) {
                                $parts[] = $article['content'];
                            }
                        }
                    }
                }
            }

            if (!empty($result['nature'])) {
                $parts[] = $result['nature'];
            }
        }

        return implode(' ', $parts);
    }

    /**
     * Détecte les raisons de difficultés dans un texte via correspondance de mots-clés.
     *
     * Chaque reason n'apparaît qu'une fois (confidence la plus haute).
     *
     * @return array<array{reason: string, confidence: float, excerpt: string}>
     */
    protected function extractReasonsFromText(string $text): array
    {
        $lowerText = strtolower($text);
        $found     = [];

        foreach (self::DIFFICULTY_KEYWORDS as $reason => $groups) {
            // Phrases exactes → confidence 0.95
            foreach ($groups['exact'] as $phrase) {
                if (str_contains($lowerText, $phrase)) {
                    $found[$reason] = [
                        'reason'     => $reason,
                        'confidence' => 0.95,
                        'excerpt'    => $this->extractExcerpt($text, $phrase),
                    ];
                    break;
                }
            }

            // Mots-clés partiels → confidence 0.75 (seulement si aucune phrase exacte trouvée)
            if (!isset($found[$reason])) {
                foreach ($groups['partial'] as $keyword) {
                    if (str_contains($lowerText, $keyword)) {
                        $found[$reason] = [
                            'reason'     => $reason,
                            'confidence' => 0.75,
                            'excerpt'    => $this->extractExcerpt($text, $keyword),
                        ];
                        break;
                    }
                }
            }
        }

        return array_values($found);
    }

    /**
     * Extrait un extrait de contexte autour du mot-clé détecté (max 200 caractères).
     */
    protected function extractExcerpt(string $text, string $keyword, int $maxLength = 200): string
    {
        $pos = stripos($text, $keyword);

        if ($pos === false) {
            $excerpt = substr($text, 0, $maxLength);
            return strlen($text) > $maxLength ? $excerpt . '...' : $excerpt;
        }

        $start   = max(0, $pos - 60);
        $excerpt = substr($text, $start, $maxLength);
        $excerpt = trim(preg_replace('/\s+/', ' ', $excerpt));

        if ($start > 0) {
            $excerpt = '...' . $excerpt;
        }
        if (($start + $maxLength) < strlen($text)) {
            $excerpt .= '...';
        }

        return $excerpt;
    }
}
