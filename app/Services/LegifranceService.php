<?php

namespace App\Services;

use App\Models\Company;
use App\Models\DifficultyReason;
use App\Services\Traits\EnrichesCompaniesBatch;
use App\Services\Traits\LogsEnrichment;
use Illuminate\Support\Facades\Log;

/**
 * Extracteur de raisons de difficultés à partir des annonces BODACC.
 *
 * ⚠️  CE SERVICE N'APPELLE PAS L'API LEGIFRANCE.
 * Il parse les annonces BODACC déjà présentes en base (bodacc_announcements)
 * pour en déduire les raisons de difficulté de l'entreprise.
 *
 * Nommage historique conservé pour ne pas casser les commandes existantes
 * (EnrichFromLegifranceCommand, route /api/companies/{siren}/enrich/legifrance).
 *
 * Pour une vraie intégration Legifrance (API DILA), voir TICKETS.md → T-02.
 */
class LegifranceService
{
    use LogsEnrichment;
    use EnrichesCompaniesBatch;

    protected function getEnrichmentSourceType(): string
    {
        return 'legifrance';
    }

    protected function getRateDelayMs(): int
    {
        // Données locales uniquement — pas d'appel réseau, pas de rate limit nécessaire
        return 0;
    }

    /**
     * Extrait et persiste les raisons de difficultés depuis les annonces BODACC de l'entreprise
     */
    public function enrichCompany(Company $company): bool
    {
        $startTime = microtime(true);

        try {
            $reasons = $this->extractReasonsFromBodacc($company);

            $added = 0;
            foreach ($reasons as $reasonData) {
                DifficultyReason::updateOrCreate(
                    [
                        'company_id' => $company->id,
                        'reason'     => $reasonData['reason'],
                    ],
                    [
                        'confidence'     => $reasonData['confidence'],
                        'source_type'    => 'bodacc',
                        'source_excerpt' => $reasonData['excerpt'],
                        'detected_date'  => now()->format('Y-m-d'),
                    ]
                );
                $added++;
            }

            $this->logEnrichment(
                $company,
                $added > 0 ? 'success' : 'partial',
                $added,
                0,
                0,
                $added === 0 ? 'No difficulty reasons found in BODACC announcements' : null,
                $startTime
            );

            return true;

        } catch (\Exception $e) {
            Log::error("BODACC difficulty extraction failed for {$company->siren}", [
                'error' => $e->getMessage(),
            ]);

            $this->logEnrichment($company, 'failed', 0, 0, 0, $e->getMessage(), $startTime);
            return false;
        }
    }

    /**
     * Extrait les raisons de difficultés depuis les annonces BODACC déjà en base
     */
    protected function extractReasonsFromBodacc(Company $company): array
    {
        $reasons  = [];
        $annonces = $company->bodaccAnnouncements;

        if ($annonces->isEmpty()) {
            return $reasons;
        }

        foreach ($annonces as $annonce) {
            $category        = $annonce->category ?? '';
            $content         = strtolower($annonce->content ?? '');

            // Liquidation judiciaire (via category enum — fiabilité maximale)
            if ($category === 'liquidation') {
                $reasons[] = [
                    'reason'     => 'insolvency',
                    'confidence' => 0.95,
                    'excerpt'    => 'Liquidation judiciaire | ' . $this->extractCleanText($annonce->content),
                ];
            }

            // Redressement judiciaire
            if ($category === 'judicial_recovery') {
                $reasons[] = [
                    'reason'     => 'liquidity_crisis',
                    'confidence' => 0.90,
                    'excerpt'    => 'Redressement judiciaire | ' . $this->extractCleanText($annonce->content),
                ];
            }

            // Sauvegarde judiciaire
            if ($category === 'safeguard' || str_contains($content, 'sauvegarde')) {
                $reasons[] = [
                    'reason'     => 'debt_burden',
                    'confidence' => 0.85,
                    'excerpt'    => 'Sauvegarde | ' . $this->extractCleanText($annonce->content),
                ];
            }

            // Cessation détectée dans le texte (fallback si pas de raison encore)
            if (str_contains($content, 'cessation') && empty($reasons)) {
                $reasons[] = [
                    'reason'     => 'insolvency',
                    'confidence' => 0.80,
                    'excerpt'    => 'Cessation détectée | ' . $this->extractCleanText($annonce->content),
                ];
            }

            // Montant de dette détecté dans le texte (indicateur supplémentaire)
            if (preg_match('/(\d+[\s,.]?\d*)\s*(euros?|€)/i', $content, $matches)) {
                $montant = (int) str_replace([' ', ',', '.'], '', $matches[1]);
                if ($montant > 100000) {
                    $reasons[] = [
                        'reason'     => 'debt_burden',
                        'confidence' => 0.75,
                        'excerpt'    => "Dette: {$matches[0]} | " . $this->extractCleanText($annonce->content),
                    ];
                }
            }
        }

        // Dédupliquer : garder la première occurrence de chaque reason (confidence la plus haute)
        $uniqueReasons = [];
        $seen          = [];
        foreach ($reasons as $reason) {
            $key = $reason['reason'];
            if (!isset($seen[$key])) {
                $uniqueReasons[] = $reason;
                $seen[$key]      = true;
            }
        }

        return $uniqueReasons;
    }

    /**
     * Nettoie le contenu d'une annonce BODACC pour l'excerpt
     * (retire le JSON, normalise les espaces, tronque proprement)
     */
    protected function extractCleanText(string $content, int $maxLength = 200): string
    {
        // Retirer les blocs JSON imbriqués
        $text = $content;
        while (preg_match('/\{(?:[^{}]|(?R))*\}/x', $text)) {
            $text = preg_replace('/\{[^{}]*\}/', '', $text);
        }

        // Normaliser les pipes et les espaces multiples
        $text = preg_replace('/\s*\|\s*/', ' | ', $text);
        $text = preg_replace('/\|\s*\|/', '|', $text);
        $text = preg_replace('/\s+/', ' ', $text);
        $text = trim($text);

        // Tronquer sans couper un mot
        if (strlen($text) > $maxLength) {
            $text      = substr($text, 0, $maxLength);
            $lastSpace = strrpos($text, ' ');
            $text      = $lastSpace !== false ? substr($text, 0, $lastSpace) : $text;
            $text     .= '...';
        }

        return $text;
    }
}
