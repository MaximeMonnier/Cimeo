<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Models\Company;
use Illuminate\Http\JsonResponse;

/**
 * Contrôleur pour les données d'enrichissement des entreprises
 */
class CompanyEnrichmentController extends Controller
{
    /**
     * Récupère toutes les données enrichies d'une entreprise
     */
    public function show(Company $company): JsonResponse
    {
        return response()->json([
            'difficulty_reasons' => $company->difficultyReasons()
                ->orderBy('confidence', 'desc')
                ->get()
                ->map(fn($reason) => [
                    'id' => $reason->id,
                    'reason' => $reason->reason,
                    'confidence' => (float) $reason->confidence,
                    'source_type' => $reason->source_type,
                    'source_excerpt' => $reason->source_excerpt,
                    'detected_date' => $reason->detected_date,
                ]),

            'procedure_timeline' => $company->procedureTimeline()
                ->orderBy('event_date', 'desc')
                ->get()
                ->map(fn($event) => [
                    'id' => $event->id,
                    'event_type' => $event->event_type,
                    'event_date' => $event->event_date,
                    'description' => $event->details, // mappé depuis 'details'
                    'court_name' => null, // TODO: ajouter depuis BODACC si disponible
                    'case_number' => null, // TODO: ajouter depuis BODACC si disponible
                ]),

            'financial_data' => $company->financialData()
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
                ]),

            'officers' => $company->officers()
                ->whereNull('removal_date')
                ->orderBy('appointment_date', 'desc')
                ->get()
                ->map(fn($officer) => [
                    'id' => $officer->id,
                    'full_name' => $officer->name,
                    'role' => $officer->role,
                    'role_type' => $officer->role_type,
                    'appointment_date' => $officer->appointment_date,
                ]),

            'documents' => $company->documents()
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
                ]),

            'valuation' => $company->valuationInputs()
                ->orderBy('fiscal_year', 'desc')
                ->first(),

            'enrichment_stats' => [
                'has_difficulty_reasons' => $company->difficultyReasons()->exists(),
                'has_timeline' => $company->procedureTimeline()->exists(),
                'has_financials' => $company->financialData()->exists(),
                'has_officers' => $company->officers()->exists(),
                'has_valuation' => $company->valuationInputs()->exists(),
                'last_enriched' => $company->enrichmentLogs()->latest()->first()?->created_at,
            ],
        ]);
    }
}
