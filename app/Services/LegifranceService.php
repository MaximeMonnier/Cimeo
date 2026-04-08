<?php

namespace App\Services;

use App\Http\Integrations\Dila\DilaConnector;
use App\Http\Integrations\Dila\Requests\ConsultArticleRequest;
use App\Http\Integrations\Dila\Requests\ConsultLegiPartRequest;
use App\Http\Integrations\Dila\Requests\SearchLegifranceRequest;
use App\Models\Company;
use App\Models\DifficultyReason;
use App\Services\Traits\HandlesNetworkErrors;
use App\Services\Traits\LogsEnrichment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Service d'enrichissement des raisons de difficultés.
 *
 * Stratégie principale : analyse le contenu des annonces BODACC déjà stockées
 * en base (relation bodaccAnnouncements) — aucun appel API externe requis.
 *
 * L'API DILA Legifrance (PISTE) est utilisée pour les autres fonctions
 * (getArticle, searchCode, searchJurisprudence…) mais pas pour enrichCompany,
 * car le fond BODACC n'existe pas sur le endpoint /search de Légifrance
 * (BODACC dispose de sa propre API DILA distincte).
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
     * Enrichit une entreprise en extrayant les raisons de difficulté
     * depuis les annonces BODACC déjà stockées en base.
     *
     * Aucun appel API externe — utilise la relation bodaccAnnouncements.
     */
    public function enrichCompany(Company $company): bool
    {
        $startTime = microtime(true);

        if (empty($company->siren) || strlen($company->siren) !== 9) {
            $this->logEnrichment($company, 'failed', 0, 0, 0, 'SIREN invalide ou manquant', $startTime);
            return false;
        }

        try {
            $announcements = $company->bodaccAnnouncements()
                ->whereNotNull('content')
                ->select(['content', 'title'])
                ->get();

            if ($announcements->isEmpty()) {
                $this->logEnrichment(
                    $company, 'partial', 0, 0, 0,
                    "Aucune annonce BODACC en base pour {$company->siren}",
                    $startTime
                );
                return true;
            }

            $fullText = $announcements
                ->pluck('content')
                ->filter()
                ->implode(' ');

            // Inclure les titres dans l'analyse
            $titleText = $announcements
                ->pluck('title')
                ->filter()
                ->implode(' ');

            $reasons = $this->extractReasonsFromText($fullText . ' ' . $titleText);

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
                        'source_type'    => 'bodacc_local',
                        'source_excerpt' => $reasonData['excerpt'],
                        'detected_date'  => now()->format('Y-m-d'),
                    ]
                );

                $exists ? $updated++ : $added++;
            }

            $this->logEnrichment($company, 'success', $added, $updated, 0, null, $startTime);
            return true;

        } catch (\Throwable $e) {
            Log::error("LegifranceService::enrichCompany failed for {$company->siren}", [
                'error' => $e->getMessage(),
            ]);
            $this->logEnrichment($company, 'failed', 0, 0, 0, $e->getMessage(), $startTime);
            return false;
        }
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

    // ─────────────────────────────────────────────────────────────────────────
    // Méthodes API génériques (PISTE v3 — documentation officielle DILA)
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Récupère le texte complet d'un article Légifrance.
     *
     * @param  string $id  Identifiant LEGI (ex: "LEGIARTI000006307920")
     * @return array|null  Données brutes JSON de l'article, ou null si erreur
     */
    public function getArticle(string $id): ?array
    {
        try {
            $response = $this->connector->send(new ConsultArticleRequest($id));

            if ($response->status() === 401) {
                $this->connector->invalidateToken();
                $response = $this->connector->send(new ConsultArticleRequest($id));
            }

            return $response->successful() ? $response->json() : null;
        } catch (\Throwable $e) {
            Log::error("LegifranceService::getArticle failed for id={$id}", ['error' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * Récupère le texte complet d'un texte législatif à une date donnée.
     *
     * @param  string $textId  Identifiant LEGIFRANCE (ex: "LEGITEXT000038359719")
     * @param  int    $date    Timestamp en millisecondes (ex: 1561132975000)
     * @return array|null
     */
    public function getTexteComplet(string $textId, int $date): ?array
    {
        try {
            $response = $this->connector->send(new ConsultLegiPartRequest($textId, $date));

            if ($response->status() === 401) {
                $this->connector->invalidateToken();
                $response = $this->connector->send(new ConsultLegiPartRequest($textId, $date));
            }

            return $response->successful() ? $response->json() : null;
        } catch (\Throwable $e) {
            Log::error("LegifranceService::getTexteComplet failed for textId={$textId}", ['error' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * Recherche dans un code juridique (CODE_ETAT ou CODE_DATE).
     *
     * @param  string $mot      Terme à rechercher dans les articles
     * @param  string $nomCode  Nom exact du code (ex: "Code des assurances")
     * @param  string $etat     "ETAT" (en vigueur) ou "DATE" (historique)
     * @return array|null       Résultats bruts JSON
     */
    public function searchCode(string $mot, string $nomCode, string $etat = 'ETAT'): ?array
    {
        $fond = $etat === 'DATE' ? 'CODE_DATE' : 'CODE_ETAT';

        return $this->search($fond, [
            'champs' => [[
                'typeChamp' => 'ARTICLE',
                'criteres'  => [['typeRecherche' => 'UN_DES_MOTS', 'valeur' => $mot, 'operateur' => 'ET']],
                'operateur' => 'ET',
            ]],
            'filtres' => [['facette' => 'TEXT_NOM_CODE', 'valeurs' => [$nomCode]]],
        ]);
    }

    /**
     * Recherche une loi par son numéro (fond LODA_ETAT).
     *
     * @param  string $numero  Numéro de la loi (ex: "2019-290")
     * @return array|null
     */
    public function searchLoi(string $numero): ?array
    {
        return $this->search('LODA_ETAT', [
            'champs' => [[
                'typeChamp' => 'NUM',
                'criteres'  => [['typeRecherche' => 'EXACTE', 'valeur' => $numero, 'operateur' => 'ET']],
                'operateur' => 'ET',
            ]],
            'filtres' => [['facette' => 'TEXT_LEGAL_STATUS', 'valeur' => 'VIGUEUR']],
        ]);
    }

    /**
     * Recherche dans les conventions collectives (fond KALI).
     *
     * @param  string $motsCles  Mots-clés (ex: "santé prévoyance")
     * @return array|null
     */
    public function searchConventionCollective(string $motsCles): ?array
    {
        return $this->search('KALI', [
            'champs' => [[
                'typeChamp' => 'TITLE',
                'criteres'  => [['typeRecherche' => 'TOUS_LES_MOTS_DANS_UN_CHAMP', 'valeur' => $motsCles, 'operateur' => 'ET']],
                'operateur' => 'ET',
            ]],
            'sort'     => 'SIGNATURE_DATE_DESC',
            'pageSize' => 25,
        ]);
    }

    /**
     * Recherche dans la jurisprudence (fond JURI) sur une période.
     *
     * @param  string $valeur     Terme de recherche (ou "*" pour tout)
     * @param  string $dateStart  Date de début au format "YYYY-MM-DD"
     * @param  string $dateEnd    Date de fin au format "YYYY-MM-DD"
     * @return array|null
     */
    public function searchJurisprudence(string $valeur, string $dateStart, string $dateEnd): ?array
    {
        return $this->search('JURI', [
            'champs' => [[
                'typeChamp' => 'ALL',
                'criteres'  => [['typeRecherche' => 'UN_DES_MOTS', 'valeur' => $valeur, 'operateur' => 'ET', 'proximite' => 2]],
                'operateur' => 'ET',
            ]],
            'filtres' => [[
                'facette' => 'DATE_DECISION',
                'dates'   => ['start' => $dateStart, 'end' => $dateEnd],
            ]],
        ]);
    }

    /**
     * Méthode de recherche générique — appelle POST /search avec le fond et la recherche donnés.
     * Gère le refresh automatique du token sur 401.
     *
     * @param  string $fond      Identifiant du fond DILA (BODACC, JURI, KALI, LODA_ETAT…)
     * @param  array  $recherche Corps de la clé "recherche" (champs, filtres, sort, etc.)
     * @return array|null        Réponse JSON ou null si erreur
     */
    public function search(string $fond, array $recherche): ?array
    {
        try {
            $request  = new SearchLegifranceRequest($fond, $recherche);
            $response = $this->connector->send($request);

            if ($response->status() === 401) {
                $this->connector->invalidateToken();
                $response = $this->connector->send(new SearchLegifranceRequest($fond, $recherche));
            }

            if (!$response->successful()) {
                Log::warning("LegifranceService::search failed", [
                    'fond'   => $fond,
                    'status' => $response->status(),
                    'body'   => substr($response->body(), 0, 300),
                ]);
                return null;
            }

            return $response->json();
        } catch (\Throwable $e) {
            Log::error("LegifranceService::search exception", ['fond' => $fond, 'error' => $e->getMessage()]);
            return null;
        }
    }

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Extrait un extrait de contexte autour du mot-clé détecté (max 200 caractères).
     * Garantit un UTF-8 valide avant insertion MySQL (utf8mb4).
     */
    protected function extractExcerpt(string $text, string $keyword, int $maxLength = 200): string
    {
        // Garantir UTF-8 valide (supprime les octets invalides issus du parsing BODACC)
        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');

        $pos = mb_stripos($text, $keyword);

        if ($pos === false) {
            $excerpt = mb_substr($text, 0, $maxLength);
            return mb_strlen($text) > $maxLength ? $excerpt . '...' : $excerpt;
        }

        $start   = max(0, $pos - 60);
        $excerpt = mb_substr($text, $start, $maxLength);
        $excerpt = trim(preg_replace('/\s+/', ' ', $excerpt));

        if ($start > 0) {
            $excerpt = '...' . $excerpt;
        }
        if (($start + $maxLength) < mb_strlen($text)) {
            $excerpt .= '...';
        }

        return $excerpt;
    }
}
