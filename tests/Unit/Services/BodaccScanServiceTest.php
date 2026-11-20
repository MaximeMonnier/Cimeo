<?php

namespace Tests\Unit\Services;

use App\DTO\Insee\InseeDto;
use App\Http\Integrations\Insee\InseeConnector;
use App\Models\BodaccScan;
use App\Services\BodaccScanService;
use App\Services\Insee\InseeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * `BodaccScanService` enrichit par SIRENE les lignes de `bodacc_scan` (1,3 M de lignes), donc
 * les Modules Vendeur et Cessions. Son incident connu — enrichissement figé sur un 429 — est
 * décrit dans ce fichier, qui le fige.
 */
class BodaccScanServiceTest extends TestCase
{
    use RefreshDatabase;

    private BodaccScanService $service;

    private MockInterface $inseeService;

    private MockInterface $inseeConnector;

    protected function setUp(): void
    {
        parent::setUp();

        $this->inseeService = Mockery::mock(InseeService::class);
        $this->inseeConnector = Mockery::mock(InseeConnector::class);

        $this->service = new BodaccScanService(
            inseeService: $this->inseeService,
            inseeConnector: $this->inseeConnector,
            // Pas de mock : NafService ne lit que la config, le mocker masquerait le format réel.
            naf: new \App\Services\NafService,
        );
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    // =========================================================================
    // enrichWithSirene — le garde-fou des 480 076 lignes
    // =========================================================================

    public function test_enrich_with_sirene_ne_rappelle_pas_si_deja_enrichi(): void
    {
        BodaccScan::create($this->parsed('555666777', 'cession_fonds', '2025-01-01') + ['enriched_at' => now()]);

        $this->inseeService->shouldNotReceive('fetch');
        $this->inseeConnector->shouldNotReceive('send');

        $this->service->enrichWithSirene('555666777');

        $this->assertTrue(true, 'Aucun appel réseau ne doit partir pour une ligne déjà enrichie.');
    }

    public function test_enrich_with_sirene_remplit_les_champs_et_pose_enriched_at(): void
    {
        BodaccScan::create($this->parsed('123456789', 'cession_fonds', '2025-02-01'));

        $this->attendUnAppelSirene('123456789', 200);

        $this->service->enrichWithSirene('123456789');

        $record = BodaccScan::where('siren', '123456789')->first();

        $this->assertNotNull($record->enriched_at);
        $this->assertSame('47.11Z', $record->code_naf);
        $this->assertSame('21', $record->tranche_effectif);
        $this->assertSame('5499', $record->forme_juridique);
        $this->assertSame('2018-01-01', $record->date_creation_entreprise?->format('Y-m-d'));
        $this->assertNotNull($record->sirene_raw);
    }

    /**
     * ⚠️ LE test de ce fichier. `bodacc:enrich-sirene` ne retraite QUE `whereNull('enriched_at')` :
     * une ligne marquée sur un 429 est figée à jamais sans NAF. C'est ce qui a poissonné
     * **480 076 lignes** de 2022-2023.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('statutsTransitoires')]
    public function test_une_reponse_transitoire_ne_marque_jamais_la_ligne(int $statut): void
    {
        BodaccScan::create($this->parsed('222333444', 'modification', '2025-03-01'));

        $this->attendUnAppelSirene('222333444', $statut);

        $this->service->enrichWithSirene('222333444');

        $record = BodaccScan::where('siren', '222333444')->first();

        $this->assertNull($record->enriched_at, "HTTP {$statut} : la ligne doit rester retentable.");
        $this->assertNull($record->sirene_raw, "HTTP {$statut} : aucun payload d'erreur ne doit être stocké.");
    }

    /** @return array<string, array{0: int}> */
    public static function statutsTransitoires(): array
    {
        return ['rate limit' => [429], 'erreur serveur' => [500], 'passerelle' => [502]];
    }

    /** À l'inverse, un 404 est définitif : le SIREN n'existe pas, inutile de le retenter. */
    public function test_un_404_est_une_reponse_finale(): void
    {
        BodaccScan::create($this->parsed('333444555', 'modification', '2025-03-01'));

        $this->attendUnAppelSirene('333444555', 404);

        $this->service->enrichWithSirene('333444555');

        $this->assertNotNull(BodaccScan::where('siren', '333444555')->first()->enriched_at);
    }

    public function test_enrich_with_sirene_traite_toutes_les_lignes_du_siren(): void
    {
        BodaccScan::create($this->parsed('777888999', 'cession_fonds', '2025-01-10'));
        BodaccScan::create($this->parsed('777888999', 'modification', '2025-02-20'));

        $this->attendUnAppelSirene('777888999', 200);

        $this->service->enrichWithSirene('777888999');

        $this->assertSame(2, BodaccScan::where('siren', '777888999')->whereNotNull('enriched_at')->count());
    }

    /** L'enrichissement est scopé à l'année : une ligne d'une autre année n'est pas touchée. */
    public function test_enrich_with_sirene_reste_dans_son_annee(): void
    {
        DB::table('bodacc_scan')->insert([
            $this->parsed('888999000', 'modification', '2025-04-01'),
            $this->parsed('888999000', 'modification', '2024-04-01', 2024),
        ]);

        $this->attendUnAppelSirene('888999000', 200);

        $this->service->enrichWithSirene('888999000', 2025);

        $lignes = DB::table('bodacc_scan')->where('siren', '888999000')->pluck('enriched_at', 'scan_year');

        $this->assertNotNull($lignes[2025]);
        $this->assertNull($lignes[2024], "L'année demandée seule doit être enrichie.");
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    /** @return array<string, mixed> */
    private function parsed(string $siren, string $typeAnnonce, string $datePublication, int $scanYear = 2025): array
    {
        return [
            'siren' => $siren,
            'type_annonce' => $typeAnnonce,
            'date_publication' => $datePublication,
            'scan_year' => $scanYear,
            'source' => 'bodacc_'.$scanYear,
        ];
    }

    /**
     * ⚠️ `status()` doit être stubé : c'est sur lui que porte le garde-fou. Un mock qui ne rend
     * que `json()` fait sortir le service avant tout write — c'est ce qui faisait échouer les
     * anciens tests, à cause du correctif et non d'une régression.
     */
    private function attendUnAppelSirene(string $siren, int $statut): void
    {
        $response = Mockery::mock(\Saloon\Http\Response::class);
        $response->shouldReceive('status')->andReturn($statut);
        $response->shouldReceive('json')->andReturn($statut === 200 ? [
            'uniteLegale' => [
                'siren' => $siren,
                'trancheEffectifsUniteLegale' => '21',
                'dateCreationUniteLegale' => '2018-01-01',
                'periodesUniteLegale' => [[
                    'activitePrincipaleUniteLegale' => '47.11Z',
                    'categorieJuridiqueUniteLegale' => '5499',
                ]],
            ],
        ] : ['message' => 'erreur', 'http_status_code' => $statut]);

        $this->inseeService->shouldReceive('fetch')->once()->with($siren)->andReturn(new InseeDto(
            siren: $siren,
            name: 'FAKE SA',
            activity: '47.11Z',
            effectifs: 10,
            categorie: null,
            creationDate: '2018-01-01',
            address: null,
            status: 'O',
            apeLabel: null,
        ));

        $this->inseeConnector->shouldReceive('send')->once()->andReturn($response);
    }
}
