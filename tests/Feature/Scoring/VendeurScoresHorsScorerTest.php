<?php

namespace Tests\Feature\Scoring;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\Support\BodaccPayload;
use Tests\TestCase;

/**
 * Fige les scores vendeur qu'écrit `bodacc:sync-vendeurs`, lancée à la main seulement, hors du
 * domaine des scores jusqu'à son retrait (#577) : sans la clé `types_signaux`, le critère
 * `type_signaux` rend 0 point. `listings:resolve-sirens` n'écrit plus de score : la nuit recalcule
 * le vendeur dont l'annonce change (ADR-016).
 */
class VendeurScoresHorsScorerTest extends TestCase
{
    use RefreshDatabase;

    /** Annonce de modification publiée il y a un mois sauf date donnée, qui porte un changement de dirigeant. */
    private function annonceChangementDeDirigeant(string $siren, ?string $datePublication = null): void
    {
        $datePublication ??= now()->subMonth()->toDateString();

        DB::table('bodacc_scan')->insert([
            'siren' => $siren,
            'raison_sociale' => 'BOULANGERIE DU TEST',
            'type_annonce' => 'modification',
            'date_publication' => $datePublication,
            'scan_year' => Carbon::parse($datePublication)->year,
            'forme_juridique' => '5710',
            'code_naf' => '56.10A',
            'bodacc_raw' => BodaccPayload::rawModification('Changement de dirigeant : nomination du gérant'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Critère `type_signaux` tel qu'enregistré dans `vendeur_scores.details`. */
    private function critereTypeSignaux(string $siren): array
    {
        $details = DB::table('vendeur_scores')->where('siren', $siren)->value('details');

        $this->assertNotNull($details, "Aucun score vendeur écrit pour {$siren}.");

        return json_decode($details, true)['type_signaux'];
    }

    private function synchroniserLesVendeurs(): void
    {
        // La commande appelle `DB::reconnect()` après chaque lot : la connexion neuve abandonne
        // la transaction de `RefreshDatabase`, et avec elle l'annonce et la société créée.
        $db = DB::getFacadeRoot();
        DB::swap(Mockery::mock($db)->shouldReceive('reconnect')->getMock());

        try {
            $this->artisan('bodacc:sync-vendeurs')->assertSuccessful();
        } finally {
            DB::swap($db);
        }
    }

    public function test_bodacc_sync_vendeurs_note_les_types_de_signaux_aujourd_hui_a_zero(): void
    {
        $this->annonceChangementDeDirigeant('300000002');

        $this->synchroniserLesVendeurs();

        $this->assertTrue(DB::table('companies')->where('siren', '300000002')->exists());

        // Défaut corrigé par D6 (#196) : le changement de dirigeant donne des points.
        $this->assertSame(0, $this->critereTypeSignaux('300000002')['score']);
    }

    public function test_bodacc_sync_vendeurs_note_une_annonce_du_jour_seuil_des_24_mois(): void
    {
        // Même seuil que `vendeur:calculate-scores` (R56) : une date, pas une date et heure.
        $this->annonceChangementDeDirigeant('300000003', now()->subMonths(24)->toDateString());

        $this->synchroniserLesVendeurs();

        $this->assertTrue(DB::table('vendeur_scores')->where('siren', '300000003')->exists());
    }
}
