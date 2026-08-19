<?php

namespace Tests\Feature;

use App\Models\SavedSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Contrepartie d'ADR-008 : `expandFamille()` ne traduit plus un slug survivant, la traduction se
 * fait donc une fois pour toutes sur la donnée stockée.
 */
class SavedSearchFamillesMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function saved(string $name, string $query, string $createdAt): SavedSearch
    {
        $s = SavedSearch::create(['session_id' => 'visiteur-test', 'name' => $name, 'query' => $query]);
        $s->forceFill(['created_at' => $createdAt])->save();

        return $s->fresh();
    }

    /** @test */
    public function test_un_signet_sur_un_slug_eclate_est_traduit_vers_ses_filles(): void
    {
        $s = $this->saved('Resto', 'tabs[]=vendeurs&familles[]=restauration', '2026-01-01 00:00:00');

        $this->artisan('saved-searches:expand-familles', ['--before' => '2026-08-19'])
            ->assertSuccessful();

        $query = $s->fresh()->query;

        foreach (['restauration', 'restauration_traditionnelle', 'restauration_rapide', 'debits_boissons'] as $slug) {
            $this->assertStringContainsString('familles[]='.$slug, $query, "famille manquante : {$slug}");
        }

        // Les autres paramètres survivent à la réécriture.
        $this->assertStringContainsString('tabs[]=vendeurs', $query);
    }

    /** @test */
    public function test_une_recherche_posterieure_a_la_coupure_n_est_pas_touchee(): void
    {
        $s = $this->saved('Recent', 'familles[]=restauration', '2026-08-20 00:00:00');

        $this->artisan('saved-searches:expand-familles', ['--before' => '2026-08-19'])
            ->assertSuccessful();

        $this->assertSame('familles[]=restauration', $s->fresh()->query);
    }

    /** @test */
    public function test_le_dry_run_n_ecrit_rien(): void
    {
        $s = $this->saved('Resto', 'familles[]=restauration', '2026-01-01 00:00:00');

        $this->artisan('saved-searches:expand-familles', ['--before' => '2026-08-19', '--dry-run' => true])
            ->assertSuccessful();

        $this->assertSame('familles[]=restauration', $s->fresh()->query);
    }

    /** @test */
    public function test_la_passe_est_idempotente(): void
    {
        $s = $this->saved('Resto', 'familles[]=restauration', '2026-01-01 00:00:00');

        $this->artisan('saved-searches:expand-familles', ['--before' => '2026-08-19']);
        $premier = $s->fresh()->query;

        $this->artisan('saved-searches:expand-familles', ['--before' => '2026-08-19']);

        $this->assertSame($premier, $s->fresh()->query);
    }

    /** @test */
    public function test_la_coupure_est_obligatoire(): void
    {
        $this->artisan('saved-searches:expand-familles')->assertFailed();
    }
}
