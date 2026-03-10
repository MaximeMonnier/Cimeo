<?php

namespace App\Services;

use App\Models\Company;
use App\Models\ProcedureTimeline;
use App\Services\Traits\EnrichesCompaniesBatch;
use App\Services\Traits\LogsEnrichment;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Extracteur de timeline de procédures à partir des annonces BODACC.
 *
 * ⚠️  CE SERVICE N'APPELLE PAS L'API BOAMP.
 * Il parse les annonces BODACC déjà présentes en base (bodacc_announcements)
 * pour reconstituer la chronologie de la procédure collective de l'entreprise.
 *
 * Nommage historique conservé pour ne pas casser les commandes existantes
 * (EnrichFromBoampCommand, route /api/companies/{siren}/enrich/boamp).
 *
 * Pour une vraie intégration BOAMP (API officielle), voir TICKETS.md → T-02.
 */
class BoampService
{
    use LogsEnrichment;
    use EnrichesCompaniesBatch;

    protected function getEnrichmentSourceType(): string
    {
        return 'boamp';
    }

    protected function getRateDelayMs(): int
    {
        // Données locales uniquement — pas d'appel réseau, pas de rate limit nécessaire
        return 0;
    }

    /**
     * Extrait et persiste la timeline de procédure depuis les annonces BODACC de l'entreprise
     */
    public function enrichCompany(Company $company): bool
    {
        $startTime = microtime(true);

        try {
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
                        'details' => $eventData['description'],
                        'source'  => 'bodacc',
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
                $added === 0 ? 'No timeline events found in BODACC announcements' : null,
                $startTime
            );

            return true;

        } catch (\Exception $e) {
            Log::error("BODACC timeline extraction failed for {$company->siren}", [
                'error' => $e->getMessage(),
            ]);

            $this->logEnrichment($company, 'failed', 0, 0, 0, $e->getMessage(), $startTime);
            return false;
        }
    }

    /**
     * Reconstitue la timeline de procédure depuis les annonces BODACC en base
     */
    protected function extractTimelineFromBodacc(Company $company): array
    {
        $events   = [];
        $annonces = $company->bodaccAnnouncements()->orderBy('date')->get();

        if ($annonces->isEmpty()) {
            return $events;
        }

        foreach ($annonces as $annonce) {
            $category    = $annonce->category ?? '';
            $content     = strtolower($annonce->content ?? '');
            $dateAnnonce = $annonce->date ? Carbon::parse($annonce->date) : now();

            // Détection du type d'événement principal via la category (plus fiable que le texte)
            $eventType = $this->detectEventType($category, $content);

            if ($eventType) {
                $description = $this->buildEventDescription($eventType, $annonce);
                $courtName   = $this->extractCourtName($content);
                $caseNumber  = $this->extractCaseNumber($content);

                if ($courtName) {
                    $description .= " - Tribunal: {$courtName}";
                }
                if ($caseNumber) {
                    $description .= " - RG: {$caseNumber}";
                }

                $events[] = [
                    'event_type'  => $eventType,
                    'event_date'  => $dateAnnonce->format('Y-m-d'),
                    'description' => $description,
                ];
            }

            // Événements complémentaires détectés dans le texte
            if (str_contains($content, 'ouverture') && !$eventType) {
                $events[] = [
                    'event_type'  => 'procedure_opening',
                    'event_date'  => $dateAnnonce->format('Y-m-d'),
                    'description' => 'Ouverture de la procédure collective',
                ];
            }

            if (str_contains($content, 'clôture')) {
                $events[] = [
                    'event_type'  => 'procedure_closure',
                    'event_date'  => $dateAnnonce->format('Y-m-d'),
                    'description' => 'Clôture de la procédure',
                ];
            }

            if (str_contains($content, 'plan de') || str_contains($content, 'plan')) {
                $events[] = [
                    'event_type'  => 'plan_adoption',
                    'event_date'  => $dateAnnonce->format('Y-m-d'),
                    'description' => "Adoption d'un plan de redressement",
                ];
            }
        }

        return $this->deduplicateEvents($events);
    }

    /**
     * Détecte le type d'événement (priorité : category enum > contenu texte)
     */
    protected function detectEventType(string $category, string $content): ?string
    {
        // Détection via category enum (fiabilité maximale)
        return match ($category) {
            'liquidation'       => 'liquidation_judgment',
            'judicial_recovery' => 'recovery_judgment',
            'safeguard'         => 'safeguard_judgment',
            default             => $this->detectEventTypeFromText($content),
        };
    }

    /**
     * Détection de secours par analyse du contenu texte
     */
    protected function detectEventTypeFromText(string $content): ?string
    {
        if (str_contains($content, 'liquidation'))  return 'liquidation_judgment';
        if (str_contains($content, 'redressement')) return 'recovery_judgment';
        if (str_contains($content, 'sauvegarde'))   return 'safeguard_judgment';
        if (str_contains($content, 'conversion'))   return 'procedure_conversion';
        if (str_contains($content, 'résolution'))   return 'plan_termination';

        return null;
    }

    /**
     * Construit la description lisible d'un événement de procédure
     */
    protected function buildEventDescription(string $eventType, $annonce): string
    {
        $labels = [
            'liquidation_judgment'  => 'Jugement de liquidation judiciaire',
            'recovery_judgment'     => 'Jugement de redressement judiciaire',
            'safeguard_judgment'    => 'Jugement de sauvegarde',
            'procedure_opening'     => 'Ouverture de procédure collective',
            'procedure_closure'     => 'Clôture de procédure',
            'procedure_conversion'  => 'Conversion de procédure',
            'plan_adoption'         => "Adoption d'un plan",
            'plan_termination'      => 'Résolution du plan',
        ];

        $description = $labels[$eventType] ?? 'Événement de procédure';

        if ($annonce->numero_annonce) {
            $description .= " (Annonce {$annonce->numero_annonce})";
        }

        return $description;
    }

    /**
     * Extrait le nom du tribunal depuis le texte de l'annonce
     */
    protected function extractCourtName(string $text): ?string
    {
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
     * Extrait le numéro de rôle général (RG) depuis le texte de l'annonce
     */
    protected function extractCaseNumber(string $text): ?string
    {
        if (preg_match('/(?:rg\s*[:\s]?\s*)?(\d{4}\/\d+)/i', $text, $matches)) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Déduplique les événements par (event_type + event_date)
     */
    protected function deduplicateEvents(array $events): array
    {
        $unique = [];
        $seen   = [];

        foreach ($events as $event) {
            $key = $event['event_type'] . '_' . $event['event_date'];
            if (!isset($seen[$key])) {
                $unique[] = $event;
                $seen[$key] = true;
            }
        }

        return $unique;
    }
}
