<?php

namespace Tests\Feature;

use App\Models\BodaccScan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * `--priority` restreint l'enrichissement aux SIREN qui alimentent réellement un écran
 * (cessions + `vendeur_potentiels`). Le débit étant plafonné par l'INSEE, c'est le seul
 * levier disponible sur un backfill d'année entière — l'ordre naturel est alphabétique.
 */
class EnrichSirenePriorityTest extends TestCase
{
    use RefreshDatabase;

    private function annonce(string $siren, string $type): void
    {
        BodaccScan::create([
            'scan_year'        => 2026,
            'siren'            => $siren,
            'type_annonce'     => $type,
            'date_publication' => '2026-03-01',
            'numero_annonce'   => 'A-' . $siren,
        ]);
    }

    /** La requête de sélection de la commande, isolée pour être vérifiable. */
    private function perimetrePrioritaire(): array
    {
        return BodaccScan::whereNull('enriched_at')
            ->where('scan_year', 2026)
            ->where(function ($q) {
                $q->where('type_annonce', 'cession_fonds')
                  ->orWhereExists(fn ($sub) => $sub->selectRaw('1')
                      ->from('vendeur_potentiels as vp')
                      ->whereColumn('vp.siren', 'bodacc_scan.siren'));
            })
            ->distinct()
            ->pluck('siren')
            ->all();
    }

    /** @test */
    public function test_le_perimetre_retient_les_cessions_et_les_vendeurs_potentiels(): void
    {
        $this->annonce('100000001', 'cession_fonds');   // retenu : cession
        $this->annonce('100000002', 'modification');    // retenu : vendeur potentiel
        $this->annonce('100000003', 'modification');    // écarté : aucun écran ne l'affiche

        DB::table('vendeur_potentiels')->insert([
            'siren' => '100000002', 'nb_signaux' => 3, 'rebuilt_at' => now(),
        ]);

        $this->assertEqualsCanonicalizing(
            ['100000001', '100000002'],
            $this->perimetrePrioritaire()
        );
    }

    /** @test */
    public function test_une_ligne_deja_enrichie_reste_hors_perimetre(): void
    {
        $this->annonce('100000001', 'cession_fonds');
        BodaccScan::where('siren', '100000001')->update(['enriched_at' => now()]);

        $this->assertSame([], $this->perimetrePrioritaire());
    }

    /** @test */
    public function test_la_commande_accepte_l_option(): void
    {
        $this->artisan('bodacc:enrich-sirene', ['--year' => 2026, '--priority' => true])
            ->expectsOutputToContain('Périmètre prioritaire')
            ->assertSuccessful();
    }
}
