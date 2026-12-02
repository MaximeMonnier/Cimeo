<?php

use App\Models\Company;
use App\Models\CompanyValuation;
use App\Models\FinancialData;
use App\Models\OpportunityScore;
use App\Repository\CompanyRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
 * Compteurs de la page Opportunités, sur les entreprises scorées.
 */
uses(RefreshDatabase::class);

test('les données financières comptent les entreprises scorées qui ont un exercice, de toute source', function (): void {
    $sources = ['ratios_bce_inpi', 'inpi_stock', 'pdf', 'datainfogreffe'];

    foreach ($sources as $source) {
        $entreprise = Company::factory()->create();
        OpportunityScore::factory()->create(['company_id' => $entreprise->id]);
        FinancialData::factory()->create(['company_id' => $entreprise->id, 'source' => $source]);
    }

    OpportunityScore::factory()->create(['company_id' => Company::factory()->create()->id]);
    FinancialData::factory()->create(['company_id' => Company::factory()->create()->id]);

    expect(app(CompanyRepository::class)->getOpportunitiesStats())
        ->total->toBe(5)
        ->with_financial_data->toBe(count($sources));
});

test('une entreprise compte une fois, valorisée, récente ou retirée', function (): void {
    $recente = Company::factory()->create(['procedure_date' => now()->subMonth()->toDateString()]);
    OpportunityScore::factory()->create(['company_id' => $recente->id, 'score' => 80, 'level' => 'excellent']);
    CompanyValuation::factory()->create(['company_id' => $recente->id]);
    FinancialData::factory()->create(['company_id' => $recente->id, 'fiscal_year_end' => '2023-12-31']);
    FinancialData::factory()->create(['company_id' => $recente->id, 'fiscal_year_end' => '2024-12-31']);

    $ancienne = Company::factory()->create(['procedure_date' => now()->subYear()->toDateString()]);
    OpportunityScore::factory()->create(['company_id' => $ancienne->id, 'score' => 41, 'level' => 'medium']);

    $retiree = Company::factory()->create();
    OpportunityScore::factory()->create(['company_id' => $retiree->id, 'score' => 10, 'level' => 'low']);
    $retiree->delete();

    expect(app(CompanyRepository::class)->getOpportunitiesStats())
        ->total->toBe(2)
        ->by_level->toBe(['excellent' => 1, 'good' => 0, 'medium' => 1, 'low' => 0])
        ->avg_score->toBe(60.5)
        ->with_valuation->toBe(1)
        ->with_financial_data->toBe(1)
        ->recent_3months->toBe(1);
});
