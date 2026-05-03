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

        return $this->apiSuccess([
            'difficulty_reasons' => $difficultyReasons,
            'procedure_timeline' => $procedureTimeline,
            'financial_data'     => $financialData,
            'officers'           => $officers,
            'documents'          => $documents,
            'valuation'          => $valuation,

            'enrichment_stats' => [
                'has_difficulty_reasons' => $difficultyReasons->isNotEmpty(),
                'has_timeline'           => $procedureTimeline->isNotEmpty(),
                'has_financials'         => $financialData->isNotEmpty(),
                'has_officers'           => $officers->isNotEmpty(),
                'has_valuation'          => $valuation !== null,
                'last_enriched'          => $company->enrichmentLogs()->latest()->value('created_at'),
            ],
        ]);
    }
}
