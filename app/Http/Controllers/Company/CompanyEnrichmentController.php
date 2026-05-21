<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\ApiResponds;
use App\Models\Company;
use App\Services\ProcedureTimelineService;
use Illuminate\Http\JsonResponse;

/**
 * Contrôleur pour les données d'enrichissement des entreprises
 */
class CompanyEnrichmentController extends Controller
{
    use ApiResponds;

    public function __construct(
        protected ProcedureTimelineService $timelineService
    ) {}

    /**
     * Récupère toutes les données enrichies d'une entreprise
     */
    public function show(Company $company): JsonResponse
    {
        abort_unless(auth()->check(), 403);

        // Texte brut des annonces BODACC pour extraction de tribunal/numéro
        $bodaccText = $company->bodaccAnnouncements()
            ->whereNotNull('content')
            ->orderBy('date', 'desc')
            ->value('content') ?? '';
        $difficultyReasons = $company->difficultyReasons()
            ->orderBy('confidence', 'desc')
            ->get()
            ->map(fn($reason) => [
                'id' => $reason->id,
                'reason' => $reason->reason,
                'confidence' => (float) $reason->confidence,
                'source_type' => $reason->source_type,
                'source_excerpt' => $reason->source_excerpt,
                'detected_date' => $reason->detected_date,
            ]);

        $courtName  = $bodaccText ? $this->timelineService->extractCourtName($bodaccText) : null;
        $caseNumber = $bodaccText ? $this->timelineService->extractCaseNumber($bodaccText) : null;

        $procedureTimeline = $company->procedureTimeline()
            ->orderBy('event_date', 'desc')
            ->get()
            ->map(fn($event) => [
                'id'          => $event->id,
                'event_type'  => $event->event_type,
                'event_date'  => $event->event_date,
                'description' => $event->details, // mappé depuis 'details'
                'court_name'  => $courtName,
                'case_number' => $caseNumber,
            ]);

        $financialData = $company->financialData()
            ->orderBy('fiscal_year_end', 'desc')
            ->limit(3)
            ->get()
            ->map(fn($data) => [
                'id' => $data->id,
                'fiscal_year' => $data->fiscal_year_end ? date('Y', strtotime($data->fiscal_year_end)) : null,
                'revenue' => $data->revenue,
                'profit' => $data->profit,
                'ebitda' => $data->ebitda,
                'debt' => $data->total_liabilities,
                'debt_ratio' => $data->debt_ratio,
                'liquidity_ratio' => $data->liquidity_ratio,
                'profitability_margin' => $data->profitability_ratio,
                'revenue_trend' => $data->revenue_trend,
                'profit_trend' => $data->profit_trend,
            ]);

        $officers = $company->officers()
            ->whereNull('removal_date')
            ->orderBy('appointment_date', 'desc')
            ->get()
            ->map(fn($officer) => [
                'id' => $officer->id,
                'full_name' => $officer->name,
                'role' => $officer->role,
                'role_type' => $officer->role_type,
                'appointment_date' => $officer->appointment_date,
                'birth_date' => $officer->birth_date?->format('Y-m-d'),
            ]);

        $documents = $company->documents()
            ->orderBy('document_date', 'desc')
            ->limit(10)
            ->get()
            ->map(fn($doc) => [
                'id' => $doc->id,
                'document_type' => $doc->document_type,
                'title' => $doc->title,
                'description' => $doc->description,
                'document_date' => $doc->document_date,
                'url' => $doc->url,
                'source' => $doc->source,
            ]);

        $valuation = $company->valuation;

        $today = now()->toDateString();
        $publicContracts = $company->publicContracts()
            ->orderBy('date_notification', 'desc')
            ->limit(20)
            ->get()
            ->map(fn ($c) => [
                'id'                => $c->id,
                // PublicContract::montant est casté en decimal:2 (string) côté modèle :
                // on renvoie explicitement un float pour rester cohérent avec le frontend TypeScript.
                'montant'           => $c->montant !== null ? (float) $c->montant : null,
                'duree_mois'        => $c->duree_mois,
                'date_notification' => $c->date_notification?->toDateString(),
                'date_fin_estimee'  => $c->date_fin_estimee?->toDateString(),
                'objet'             => $c->objet,
                'acheteur_siret'    => $c->acheteur_siret,
                'modification_id'   => $c->modification_id,
                'is_active'         => $c->date_fin_estimee === null || $c->date_fin_estimee->toDateString() >= $today,
            ]);

        $contractsStatsRow = $company->publicContracts()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw(
                'SUM(CASE WHEN modification_id = 0 AND (date_fin_estimee IS NULL OR date_fin_estimee >= ?) THEN 1 ELSE 0 END) as actifs',
                [$today]
            )
            ->selectRaw('COALESCE(SUM(CASE WHEN modification_id = 0 THEN montant ELSE 0 END), 0) as montant_total')
            ->first();

        $contractsStats = [
            'total' => (int) ($contractsStatsRow?->total ?? 0),
            'actifs' => (int) ($contractsStatsRow?->actifs ?? 0),
            'montant_total' => (float) ($contractsStatsRow?->montant_total ?? 0),
        ];

        return $this->apiSuccess([
            'difficulty_reasons' => $difficultyReasons,
            'procedure_timeline' => $procedureTimeline,
            'financial_data'     => $financialData,
            'officers'           => $officers,
            'documents'          => $documents,
            'valuation'          => $valuation,
            'public_contracts'   => $publicContracts,
            'contracts_stats'    => $contractsStats,

            'enrichment_stats' => [
                'has_difficulty_reasons'  => $difficultyReasons->isNotEmpty(),
                'has_timeline'            => $procedureTimeline->isNotEmpty(),
                'has_financials'          => $financialData->isNotEmpty(),
                'has_officers'            => $officers->isNotEmpty(),
                'has_valuation'           => $valuation !== null,
                'has_public_contracts'    => $publicContracts->isNotEmpty(),
                'last_enriched'           => $company->enrichmentLogs()->latest()->value('created_at'),
            ],
        ]);
    }
}
