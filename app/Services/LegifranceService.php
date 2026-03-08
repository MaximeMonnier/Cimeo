<?php

namespace App\Services;

use App\Models\Company;
use App\Models\DifficultyReason;
use App\Models\CompanyDocument;
use App\Models\EnrichmentLog;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Service d'enrichissement via Legifrance (jugements de tribunaux)
 *
 * Source gratuite - scraping autorisé (données publiques)
 * Objectif: Extraire les raisons des difficultés depuis les jugements
 */
class LegifranceService
{
    protected const BASE_URL = 'https://www.legifrance.gouv.fr';
    protected const RATE_LIMIT_MS = 0; // Pas de rate limit (données locales BODACC)

    /**
     * Recherche et enrichit les jugements d'une entreprise
     */
    public function enrichCompany(Company $company): bool
    {
        $startTime = microtime(true);

        try {
            // Pour l'instant, on simule l'extraction depuis BODACC
            // car Legifrance nécessite un accès API complexe

            // On va plutôt extraire depuis les annonces BODACC existantes
            $reasons = $this->extractReasonsFromBodacc($company);

            $added = 0;
            foreach ($reasons as $reasonData) {
                DifficultyReason::updateOrCreate(
                    [
                        'company_id' => $company->id,
                        'reason' => $reasonData['reason'],
                    ],
                    [
                        'confidence' => $reasonData['confidence'],
                        'source_type' => 'bodacc',
                        'source_excerpt' => $reasonData['excerpt'],
                        'detected_date' => now()->format('Y-m-d'),
                    ]
                );
                $added++;
            }

            // Log du succès
            $this->logEnrichment(
                $company,
                $added > 0 ? 'success' : 'partial',
                $added,
                0,
                0,
                $added === 0 ? 'No difficulty reasons found' : null,
                $startTime
            );

            return true;
        } catch (\Exception $e) {
            Log::error("Legifrance enrichment failed for {$company->siren}", [
                'error' => $e->getMessage(),
            ]);

            $this->logEnrichment($company, 'failed', 0, 0, 0, $e->getMessage(), $startTime);
            return false;
        }
    }

    /**
     * Extrait un texte propre sans JSON pour l'excerpt
     */
    protected function extractCleanText(string $content, int $maxLength = 200): string
    {
        // Enlever le JSON s'il y en a (y compris les JSON imbriqués)
        $textWithoutJson = $content;

        // Enlever les JSON de manière récursive
        while (preg_match('/\{(?:[^{}]|(?R))*\}/x', $textWithoutJson)) {
            $textWithoutJson = preg_replace('/\{[^{}]*\}/', '', $textWithoutJson);
        }

        // Nettoyer les pipes multiples
        $textWithoutJson = preg_replace('/\s*\|\s*/', ' | ', $textWithoutJson);
        $textWithoutJson = preg_replace('/\|\s*\|/', '|', $textWithoutJson);

        // Nettoyer les espaces multiples
        $textWithoutJson = preg_replace('/\s+/', ' ', $textWithoutJson);
        $textWithoutJson = trim($textWithoutJson);

        // Couper à la longueur demandée sans couper un mot
        if (strlen($textWithoutJson) > $maxLength) {
            $textWithoutJson = substr($textWithoutJson, 0, $maxLength);
            $lastSpace = strrpos($textWithoutJson, ' ');
            if ($lastSpace !== false) {
                $textWithoutJson = substr($textWithoutJson, 0, $lastSpace);
            }
            $textWithoutJson .= '...';
        }

        return $textWithoutJson;
    }

    /**
     * Extrait les raisons de difficultés depuis les annonces BODACC
     */
    protected function extractReasonsFromBodacc(Company $company): array
    {
        $reasons = [];
        $annonces = $company->bodaccAnnouncements;

        if ($annonces->isEmpty()) {
            return $reasons;
        }

        foreach ($annonces as $annonce) {
            // Analyser la catégorie et le contenu
            $category = $annonce->category ?? '';
            $content = strtolower($annonce->content ?? '');
            $announcementType = strtolower($annonce->announcement_type ?? '');

            // Liquidation judiciaire (via category enum)
            if ($category === 'liquidation') {
                $reasons[] = [
                    'reason' => 'insolvency',
                    'confidence' => 0.95,
                    'excerpt' => 'Liquidation judiciaire | ' . $this->extractCleanText($annonce->content),
                ];
            }

            // Redressement judiciaire (judicial_recovery)
            if ($category === 'judicial_recovery') {
                $reasons[] = [
                    'reason' => 'liquidity_crisis',
                    'confidence' => 0.90,
                    'excerpt' => 'Redressement judiciaire | ' . $this->extractCleanText($annonce->content),
                ];
            }

            // Sauvegarde judiciaire
            if ($category === 'safeguard' || str_contains($content, 'sauvegarde')) {
                $reasons[] = [
                    'reason' => 'debt_burden',
                    'confidence' => 0.85,
                    'excerpt' => 'Sauvegarde | ' . $this->extractCleanText($annonce->content),
                ];
            }

            // Recherche de mots-clés dans le contenu
            if (str_contains($content, 'cessation') && empty($reasons)) {
                $reasons[] = [
                    'reason' => 'insolvency',
                    'confidence' => 0.80,
                    'excerpt' => 'Cessation détectée | ' . $this->extractCleanText($annonce->content),
                ];
            }

            // Analyse des montants de dettes dans le contenu
            if (preg_match('/(\d+[\s,.]?\d*)\s*(euros?|€)/i', $content, $matches)) {
                $montant = (int) str_replace([' ', ',', '.'], '', $matches[1]);
                if ($montant > 100000) {
                    $reasons[] = [
                        'reason' => 'debt_burden',
                        'confidence' => 0.75,
                        'excerpt' => "Dette: {$matches[0]} | " . $this->extractCleanText($annonce->content),
                    ];
                }
            }
        }

        // Dédupliquer les raisons
        $uniqueReasons = [];
        $seen = [];
        foreach ($reasons as $reason) {
            $key = $reason['reason'];
            if (!isset($seen[$key])) {
                $uniqueReasons[] = $reason;
                $seen[$key] = true;
            }
        }

        return $uniqueReasons;
    }

    /**
     * Enregistre le log d'enrichissement
     */
    protected function logEnrichment(
        Company $company,
        string $status,
        int $added,
        int $updated,
        int $deleted,
        ?string $errorMessage,
        float $startTime
    ): void {
        EnrichmentLog::create([
            'company_id' => $company->id,
            'source_type' => 'legifrance',
            'status' => $status,
            'records_added' => $added,
            'records_updated' => $updated,
            'records_deleted' => $deleted,
            'error_message' => $errorMessage,
            'duration_ms' => (int) ((microtime(true) - $startTime) * 1000),
        ]);
    }

    /**
     * Enrichit plusieurs entreprises (batch)
     */
    public function enrichCompanies(iterable $companies): array
    {
        $stats = [
            'total' => 0,
            'success' => 0,
            'failed' => 0,
        ];

        foreach ($companies as $company) {
            $stats['total']++;

            if ($this->enrichCompany($company)) {
                $stats['success']++;
            } else {
                $stats['failed']++;
            }

            // Rate limiting
            usleep(self::RATE_LIMIT_MS * 1000);
        }

        return $stats;
    }
}
