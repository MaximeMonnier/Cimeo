<?php

namespace Database\Seeders;

use App\Models\BodaccScan;
use App\Models\Company;
use App\Models\CompanyOfficer;
use App\Models\CompanyValuation;
use App\Models\FinancialData;
use App\Models\OpportunityScore;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeder de développement — simule les données de production :
 *   - BODACC 2022-2025 (historique + récent)
 *   - Enrichissement INPI (capital, dirigeant, date_naissance)
 *   - DataInfogreffe / INPI comptes annuels (financial_data)
 *   - Scores M&A et valorisations calculés
 *
 * Usage : php artisan db:seed --class=DevDataSeeder
 */
class DevDataSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment('local', 'testing')) {
            $this->command->error('DevDataSeeder must only run in local or testing environments. Aborting.');
            return;
        }

        $this->command->info('Seeding dev data...');

        $this->seedBodaccScan();
        $this->seedCompanies();

        $this->command->info('Done. Résumé :');
        $this->command->table(
            ['Table', 'Lignes'],
            [
                ['bodacc_scan', DB::table('bodacc_scan')->count()],
                ['companies', Company::count()],
                ['financial_data', DB::table('financial_data')->count()],
                ['opportunity_scores', DB::table('opportunity_scores')->count()],
                ['company_valuations', DB::table('company_valuations')->count()],
                ['company_officers', DB::table('company_officers')->count()],
            ]
        );
    }

    private function seedBodaccScan(): void
    {
        $this->command->info('  → bodacc_scan (2022-2025)...');

        // Historique 2022-2023 : gros volumes, enrichissement INPI partiel
        foreach ([2022, 2023] as $year) {
            // Cessions (type principal du module Cessions)
            BodaccScan::factory()->count(180)->cession()->forYear($year)->withInpi()->create();
            BodaccScan::factory()->count(120)->cession()->forYear($year)->create();

            // Modifications et radiations
            BodaccScan::factory()->count(200)->forYear($year)->withInpi()->create([
                'type_annonce' => 'modification',
            ]);
            BodaccScan::factory()->count(100)->forYear($year)->create([
                'type_annonce' => 'radiation',
            ]);
        }

        // 2024-2025 : volumes plus faibles, enrichissement plus complet
        foreach ([2024, 2025] as $year) {
            BodaccScan::factory()->count(100)->cession()->forYear($year)->withInpi()->create();
            BodaccScan::factory()->count(60)->cession()->forYear($year)->create();
            BodaccScan::factory()->count(80)->forYear($year)->withInpi()->create([
                'type_annonce' => 'modification',
            ]);
            BodaccScan::factory()->count(40)->forYear($year)->create([
                'type_annonce' => 'radiation',
            ]);
        }
    }

    private function seedCompanies(): void
    {
        $this->command->info('  → companies (liquidations, redressements, saines)...');

        // --- Liquidations : top des cibles M&A ---
        $liquidations = Company::factory()->count(80)->liquidation()->withInpi()->create();
        $this->attachScores($liquidations->take(65), 'random');
        $this->attachValuations($liquidations->take(40));
        $this->attachOfficers($liquidations, liquidateur: true);
        $this->attachFinancials($liquidations->take(50));

        // --- Redressements judiciaires ---
        $redressements = Company::factory()->count(60)->redressement()->withInpi()->create();
        $this->attachScores($redressements->take(50), 'good');
        $this->attachValuations($redressements->take(35));
        $this->attachOfficers($redressements);
        $this->attachFinancials($redressements->take(40));

        // --- Procédures collectives diverses ---
        $procedures = Company::factory()->count(40)->create([
            'health_status' => 'collective_procedure',
            'is_target'     => true,
        ]);
        $this->attachScores($procedures->take(30), 'random');
        $this->attachOfficers($procedures);
        $this->attachFinancials($procedures->take(20));

        // --- En difficulté ---
        $difficulty = Company::factory()->count(30)->create([
            'health_status' => 'in_difficulty',
            'is_target'     => true,
        ]);
        $this->attachScores($difficulty->take(20), 'random');
        $this->attachOfficers($difficulty);

        // --- Saines (contexte de comparaison) ---
        $healthy = Company::factory()->count(40)->healthy()->create();
        $this->attachOfficers($healthy->take(20));
        $this->attachFinancials($healthy->take(25));
    }

    private function attachScores($companies, string $profile = 'random'): void
    {
        foreach ($companies as $company) {
            $factory = OpportunityScore::factory()->for($company);
            $score   = match ($profile) {
                'good'   => $factory->good(),
                'excellent' => $factory->excellent(),
                default  => $factory,
            };
            $score->create();
        }
    }

    private function attachValuations($companies): void
    {
        foreach ($companies as $company) {
            CompanyValuation::factory()->for($company)->create();
        }
    }

    private function attachOfficers($companies, bool $liquidateur = false): void
    {
        foreach ($companies as $company) {
            // 1 dirigeant principal (senior pour Module Vendeur)
            $isSenior = fake()->boolean(40);
            $officer  = CompanyOfficer::factory()->for($company);
            if ($isSenior) {
                $officer->ageSenior();
            }
            $officer->create();

            // Liquidateur si procédure
            if ($liquidateur && fake()->boolean(60)) {
                CompanyOfficer::factory()->for($company)->liquidateur()->create();
            }
        }
    }

    private function attachFinancials($companies): void
    {
        foreach ($companies as $company) {
            $years = fake()->randomElements([2021, 2022, 2023, 2024], fake()->numberBetween(1, 3));
            foreach ($years as $year) {
                // Éviter les doublons (unique key company_id + fiscal_year_end)
                $exists = DB::table('financial_data')
                    ->where('company_id', $company->id)
                    ->where('fiscal_year_end', $year . '-12-31')
                    ->exists();

                if (! $exists) {
                    $factory = FinancialData::factory()->for($company)->forYear($year);

                    // Entreprises en liquidation : données déficitaires plus fréquentes
                    if ($company->health_status === 'liquidation' && fake()->boolean(60)) {
                        $factory->deficitaire();
                    }

                    $factory->create();
                }
            }
        }
    }
}
