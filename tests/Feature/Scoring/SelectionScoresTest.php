<?php

namespace Tests\Feature\Scoring;

use App\Models\Company;
use App\Models\OpportunityScore;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Fige les lignes que recalculent `scoring:calculate` et `vendeur:calculate-scores`, et le
 * planning du premier, avant que D6 (#196) ne garde les scores à jour : un score d'opportunité
 * posé n'est jamais refait, alors que son critère de fraîcheur dépend de `now()`.
 */
class SelectionScoresTest extends TestCase
{
    use RefreshDatabase;

    /** Annonce BODACC publiée il y a un mois, sauf colonne donnée ; `scan_year` suit la date. */
    private function annonce(array $colonnes): void
    {
        $colonnes += [
            'type_annonce' => 'modification',
            'date_publication' => now()->subMonth()->toDateString(),
            'forme_juridique' => '5710',
            'code_naf' => '56.10A',
        ];

        DB::table('bodacc_scan')->insert($colonnes + [
            'scan_year' => Carbon::parse($colonnes['date_publication'])->year,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_scoring_calculate_garde_aujourd_hui_un_score_ancien(): void
    {
        $company = Company::factory()->create(['siren' => '100000001', 'is_target' => true]);
        $ancien = OpportunityScore::factory()->create([
            'company_id' => $company->id,
            'score' => 1,
            'level' => 'low',
            'calculated_at' => now()->subYear(),
            'updated_at' => now()->subYear(),
        ]);

        $this->artisan('scoring:calculate')->assertSuccessful();

        $score = $ancien->fresh();

        // Défaut corrigé par D6 (#196) : le score vieux d'un an est recalculé.
        $this->assertSame(1, (int) $score->score);
        $this->assertSame($ancien->updated_at->toDateTimeString(), $score->updated_at->toDateTimeString());
    }

    public function test_le_planning_n_a_aujourd_hui_aucune_passe_force_de_scoring_calculate(): void
    {
        // Le planning de `bootstrap/app.php` ne s'enregistre qu'au démarrage d'Artisan.
        $this->artisan('schedule:list')->assertSuccessful();

        $commandes = collect(app(Schedule::class)->events())
            ->map(fn (Event $event) => (string) $event->command)
            ->filter(fn (string $commande) => str_contains($commande, 'scoring:calculate'));

        $this->assertNotEmpty($commandes, 'scoring:calculate n\'est plus planifié.');

        // Défaut corrigé par D6 (#196) : une passe `--force` recalcule les scores existants.
        $this->assertEmpty($commandes->filter(fn (string $commande) => str_contains($commande, '--force')));
    }

    public function test_vendeur_calculate_scores_n_exclut_pas_aujourd_hui_une_cession_de_l_annee_courante(): void
    {
        $this->annonce(['siren' => '200000002']);
        $this->annonce([
            'siren' => '200000002',
            'type_annonce' => 'cession_fonds',
            'date_publication' => now()->toDateString(),
        ]);

        $this->annonce(['siren' => '200000003']);
        $this->annonce([
            'siren' => '200000003',
            'type_annonce' => 'cession_fonds',
            'date_publication' => '2025-06-01',
        ]);

        $this->artisan('vendeur:calculate-scores')->assertSuccessful();

        // Défaut corrigé par D6 (#196) : cédée cette année, l'entreprise n'est plus notée ; seule
        // la première assertion changera.
        $this->assertTrue(DB::table('vendeur_scores')->where('siren', '200000002')->exists());
        $this->assertFalse(DB::table('vendeur_scores')->where('siren', '200000003')->exists());
    }
}
