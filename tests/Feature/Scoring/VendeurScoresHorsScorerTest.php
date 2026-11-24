<?php

namespace Tests\Feature\Scoring;

use App\Services\SirenResolverService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Mockery;
use Mockery\MockInterface;
use Tests\Support\BodaccPayload;
use Tests\TestCase;

/**
 * Fige les scores vendeur qu'écrivent `listings:resolve-sirens` et `bodacc:sync-vendeurs` hors de
 * `vendeur:calculate-scores`, avant que D6 (#196) ne leur fasse lire les types de signaux : sans la
 * clé `types_signaux`, le critère `type_signaux` rend 0 point jusqu'à la passe `--force`.
 * Aucun appel réseau : la résolution de SIREN est simulée.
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

    public function test_listings_resolve_sirens_note_les_types_de_signaux_aujourd_hui_a_zero(): void
    {
        $this->annonceChangementDeDirigeant('300000001');

        // Une seule annonce suffit : la porte tient la limite de débit.
        DB::table('listings')->insert([
            'source' => 'jal',
            'external_id' => 'JAL-TEST-1',
            'url' => 'https://example.test/annonce/1',
            'titre' => 'BOULANGERIE DU TEST',
            'commune' => 'Lyon',
            'departement' => '69',
            'date_publication' => now()->toDateString(),
            'siren' => null,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->mock(SirenResolverService::class, function (MockInterface $mock) {
            $mock->shouldReceive('resolve')->once()->andReturn([
                'siren' => '300000001',
                'confidence' => 90,
                'name' => 'BOULANGERIE DU TEST',
                'commune' => 'Lyon',
            ]);
            $mock->shouldReceive('panne')->andReturnNull();
        });

        $this->artisan('listings:resolve-sirens', ['--source' => 'all'])->assertSuccessful();

        // Défaut corrigé par D6 (#196) : le changement de dirigeant donne des points.
        $this->assertSame(0, $this->critereTypeSignaux('300000001')['score']);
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
