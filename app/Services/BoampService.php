<?php

namespace App\Services;

use App\Models\Company;
use App\Models\ProcedureTimeline;
use App\Models\CompanyDocument;
use App\Models\EnrichmentLog;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

/**
 * Service d'enrichissement via BOAMP (Bulletin Officiel)
 *
 * Source gratuite - données publiques
 * Objectif: Timeline détaillée des procédures collectives
 */
class BoampService
{
    protected const BASE_URL = 'https://www.boamp.fr';
    protected const RATE_LIMIT_MS = 1000; // 1 seconde entre requêtes

    /**
     * Enrichit la timeline des procédures d'une entreprise
     */
    public function enrichCompany(Company $company): bool
    {
        $startTime = microtime(true);

        try {
            // Extraire la timeline depuis les annonces BODACC existantes
            $events = $this->extractTimelineFromBodacc($company);

            $added = 0;
            foreach ($events as $eventData) {
                ProcedureTimeline::updateOrCreate(
                    [
                        'company_id' => $company->id,
                        'event_type' => $eventData['event_type'],
                        'event_date' => $eventData['event_date'],
                    ],
                    [
                        'description' => $eventData['description'],
                        'court_name' => $eventData['court_name'] ?? null,
                        'case_number' => $eventData['case_number'] ?? null,
                        'source' => 'bodacc',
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
                $added === 0 ? 'No timeline events found' : null,
                $startTime
            );

            return true;
        } catch (\Exception $e) {
            Log::error("BOAMP enrichment failed for {$company->siren}", [
                'error' => $e->getMessage(),
            ]);

            $this->logEnrichment($company, 'failed', 0, 0, 0, $e->getMessage(), $startTime);
            return false;
        }
    }

    /**
     * Extrait les événements de timeline depuis les annonces BODACC
     */
    protected function extractTimelineFromBodacc(Company $company): array
    {
        $events = [];
        $annonces = $company->annonces()->orderBy('date')->get();

        if ($annonces->isEmpty()) {
            return $events;
        }

        foreach ($annonces as $annonce) {
            $category = $annonce->category ?? '';
            $content = strtolower($annonce->content ?? '');
            $announcementType = strtolower($annonce->announcement_type ?? '');
            $dateAnnonce = $annonce->date ? Carbon::parse($annonce->date) : now();

            // Détection du type d'événement via category
            $eventType = $this->detectEventType($category, $content, $announcementType);

            if ($eventType) {
                $events[] = [
                    'event_type' => $eventType,
                    'event_date' => $dateAnnonce->format('Y-m-d'),
                    'description' => $this->buildEventDescription($eventType, $annonce),
                    'court_name' => $this->extractCourtName($content),
                    'case_number' => $this->extractCaseNumber($content),
                ];
            }

            // Événements spécifiques additionnels
            if (str_contains($content, 'ouverture')) {
                $events[] = [
                    'event_type' => 'procedure_opening',
                    'event_date' => $dateAnnonce->format('Y-m-d'),
                    'description' => 'Ouverture de la procédure collective',
                    'court_name' => $this->extractCourtName($content),
                    'case_number' => $this->extractCaseNumber($content),
                ];
            }

            if (str_contains($content, 'clôture')) {
                $events[] = [
                    'event_type' => 'procedure_closure',
                    'event_date' => $dateAnnonce->format('Y-m-d'),
                    'description' => 'Clôture de la procédure',
                    'court_name' => $this->extractCourtName($content),
                    'case_number' => $this->extractCaseNumber($content),
                ];
            }

            if (str_contains($content, 'plan de') || str_contains($content, 'plan')) {
                $events[] = [
                    'event_type' => 'plan_adoption',
                    'event_date' => $dateAnnonce->format('Y-m-d'),
                    'description' => 'Adoption d\'un plan de redressement',
                    'court_name' => $this->extractCourtName($content),
                    'case_number' => $this->extractCaseNumber($content),
                ];
            }
        }

        // Dédupliquer
        return $this->deduplicateEvents($events);
    }

    /**
     * Détecte le type d'événement
     */
    protected function detectEventType(string $category, string $content, string $announcementType): ?string
    {
        // Détection via category enum (plus fiable)
        if ($category === 'liquidation') {
            return 'liquidation_judgment';
        }

        if ($category === 'judicial_recovery') {
            return 'recovery_judgment';
        }

        if ($category === 'safeguard') {
            return 'safeguard_judgment';
        }

        // Fallback via contenu texte
        if (str_contains($content, 'liquidation')) {
            return 'liquidation_judgment';
        }

        if (str_contains($content, 'redressement')) {
            return 'recovery_judgment';
        }

        if (str_contains($content, 'sauvegarde')) {
            return 'safeguard_judgment';
        }

        if (str_contains($content, 'conversion')) {
            return 'procedure_conversion';
        }

        if (str_contains($content, 'résolution')) {
            return 'plan_termination';
        }

        return null;
    }

    /**
     * Construit la description de l'événement
     */
    protected function buildEventDescription(string $eventType, $annonce): string
    {
        $descriptions = [
            'liquidation_judgment' => 'Jugement de liquidation judiciaire',
            'recovery_judgment' => 'Jugement de redressement judiciaire',
            'safeguard_judgment' => 'Jugement de sauvegarde',
            'procedure_opening' => 'Ouverture de procédure collective',
            'procedure_closure' => 'Clôture de procédure',
            'procedure_conversion' => 'Conversion de procédure',
            'plan_adoption' => 'Adoption d\'un plan',
            'plan_termination' => 'Résolution du plan',
        ];

        $baseDescription = $descriptions[$eventType] ?? 'Événement de procédure';

        // Ajouter le numéro RG si disponible
        if ($annonce->numero_annonce) {
            $baseDescription .= " (Annonce {$annonce->numero_annonce})";
        }

        return $baseDescription;
    }

    /**
     * Extrait le nom du tribunal
     */
    protected function extractCourtName(string $text): ?string
    {
        // Patterns courants
        $patterns = [
            '/tribunal\s+(?:de\s+)?(?:commerce|judiciaire|grande\s+instance)\s+(?:de\s+)?([a-zàâçéèêëîïôûùüÿñæœ\s\-]+)/i',
            '/(?:tc|tj|tgi)\s+(?:de\s+)?([a-zàâçéèêëîïôûùüÿñæœ\s\-]+)/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $matches)) {
                return ucwords(strtolower(trim($matches[1])));
            }
        }

        return null;
    }

    /**
     * Extrait le numéro RG (Répertoire Général)
     */
    protected function extractCaseNumber(string $text): ?string
    {
        // Pattern pour numéro RG: YYYY/NNNNN ou RG YYYY/NNNNN
        if (preg_match('/(?:rg\s*[:\s]?\s*)?(\d{4}\/\d+)/i', $text, $matches)) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Déduplique les événements
     */
    protected function deduplicateEvents(array $events): array
    {
        $unique = [];
        $seen = [];

        foreach ($events as $event) {
            $key = $event['event_type'] . '_' . $event['event_date'];
            if (!isset($seen[$key])) {
                $unique[] = $event;
                $seen[$key] = true;
            }
        }

        return $unique;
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
            'source_type' => 'boamp',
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
