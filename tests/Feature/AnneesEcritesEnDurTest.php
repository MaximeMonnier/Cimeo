<?php

namespace Tests\Feature;

use App\Models\User;
use App\Repository\VendeurRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Fige trois endroits où des années sont écrites en dur (jusqu'à 2025), avant que D6 (#196) ne les
 * remplace par les années scannées : l'année en cours y est ignorée (compteur d'acquéreurs du
 * Dashboard Vendeur, réconciliation de la page Comparaison, recalcul d'un score vendeur).
 */
class AnneesEcritesEnDurTest extends TestCase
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

    public function test_get_stats_ne_compte_pas_aujourd_hui_les_acquereurs_de_l_annee_courante(): void
    {
        $this->annonce(['siren' => '400000001', 'type_annonce' => 'cession_fonds', 'date_publication' => '2025-06-01']);
        $this->annonce(['siren' => '400000002', 'type_annonce' => 'cession_fonds', 'date_publication' => now()->toDateString()]);

        // `getStats` lit d'abord le cache (`CacheKeys::VENDEUR_STATS`).
        Cache::flush();

        // Défaut corrigé par D6 (#196) : l'acquéreur de l'année en cours est compté.
        $this->assertSame(1, app(VendeurRepository::class)->getStats()['nb_acquereurs']);
    }

    public function test_la_comparaison_ramene_aujourd_hui_l_annee_courante_a_2025(): void
    {
        $this->annonce(['siren' => '400000003', 'type_annonce' => 'cession_fonds', 'date_publication' => '2025-06-01']);
        foreach (['400000004', '400000005', '400000006'] as $siren) {
            $this->annonce(['siren' => $siren, 'type_annonce' => 'cession_fonds', 'date_publication' => now()->toDateString()]);
        }

        $this->actingAs(User::factory()->create());

        $anneeCourante = $this->getJson('/api/module-cessions/comparaison/stats?year='.now()->year)->assertOk();
        $annee2025 = $this->getJson('/api/module-cessions/comparaison/stats?year=2025')->assertOk();

        $this->assertSame(1, $annee2025->json('brut_total'));

        // Défaut corrigé par D6 (#196) : l'année en cours rend ses trois cessions, pas celle de 2025.
        $this->assertSame($annee2025->json(), $anneeCourante->json());
    }

    public function test_recalculate_score_n_exclut_pas_aujourd_hui_une_cession_de_l_annee_courante(): void
    {
        $this->annonce(['siren' => '400000007']);
        $this->annonce(['siren' => '400000007', 'type_annonce' => 'cession_fonds', 'date_publication' => now()->toDateString()]);

        $this->annonce(['siren' => '400000008']);
        $this->annonce(['siren' => '400000008', 'type_annonce' => 'cession_fonds', 'date_publication' => '2025-06-01']);

        $this->actingAs(User::factory()->create());

        // Défaut corrigé par D6 (#196) : cédée cette année, l'entreprise n'est plus notée ; seul
        // le premier cas changera.
        $this->postJson('/api/module-vendeur/vendeurs/400000007/recalculate-score')
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->assertTrue(DB::table('vendeur_scores')->where('siren', '400000007')->exists());

        $this->postJson('/api/module-vendeur/vendeurs/400000008/recalculate-score')->assertNotFound();
        $this->assertFalse(DB::table('vendeur_scores')->where('siren', '400000008')->exists());
    }
}
