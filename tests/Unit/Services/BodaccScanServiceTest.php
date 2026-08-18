<?php

namespace Tests\Unit\Services;

use App\Http\Integrations\Bodacc\BodaccScanConnector;
use App\Http\Integrations\Bodacc\GetBodaccScanPage;
use App\Http\Integrations\Insee\InseeConnector;
use App\Models\BodaccScan2025;
use App\Models\BodaccScanJob;
use App\Services\BodaccScanService;
use App\Services\Insee\InseeService;
use App\DTO\Insee\InseeDto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Mockery\MockInterface;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\TestCase;

class BodaccScanServiceTest extends TestCase
{
    use RefreshDatabase;

    private BodaccScanService $service;
    private MockInterface $bodaccConnector;
    private MockInterface $inseeService;
    private MockInterface $inseeConnector;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bodaccConnector = Mockery::mock(BodaccScanConnector::class);
        $this->inseeService    = Mockery::mock(InseeService::class);
        $this->inseeConnector  = Mockery::mock(InseeConnector::class);

        $this->service = new BodaccScanService(
            bodaccConnector: $this->bodaccConnector,
            inseeService:    $this->inseeService,
            inseeConnector:  $this->inseeConnector,
            // Pas de mock : NafService ne lit que la config, le mocker masquerait le format réel.
            naf:             new \App\Services\NafService(),
            rowsPerPage:     10
        );
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    // =========================================================================
    // parseAnnonce
    // =========================================================================

    /** @test */
    public function test_parse_annonce_bodacc_a_retourne_cession_fonds(): void
    {
        $raw = $this->makeRecord([
            'registre'         => 'RCS PARIS 123456789',
            'denomination'     => 'ACME SARL',
            'familleavis'      => 'Ventes et cessions',
            'typeavis'         => 'Cession de fonds',
            'dateparution'     => '2025-01-15',
            'publicationavis'  => 'BXX20250001',
            'tribunal'         => 'TC Paris',
            'cp'               => '75001',
            'ville'            => 'Paris',
        ]);

        $result = $this->service->parseAnnonce($raw);

        $this->assertNotNull($result);
        $this->assertSame('123456789', $result['siren']);
        $this->assertSame('cession_fonds', $result['type_annonce']);
        $this->assertSame('Cession de fonds', $result['sous_type']);
        $this->assertSame('2025-01-15', $result['date_publication']);
        $this->assertSame('75001', $result['code_postal']);
        $this->assertSame('TC Paris', $result['tribunal']);
        $this->assertSame('ACME SARL', $result['raison_sociale']);
        $this->assertSame('bodacc_2025', $result['source']);
        $this->assertSame($raw, $result['bodacc_raw']);
    }

    /** @test */
    public function test_parse_annonce_bodacc_b_modif_retourne_modification(): void
    {
        $raw = $this->makeRecord([
            'registre'     => 'RCS LYON 987654321',
            'denomination' => 'TECH SAS',
            'familleavis'  => 'Créations et modifications diverses',
            'typeavis'     => 'Changement de gérant',
            'dateparution' => '2025-03-20',
            'tribunal'     => 'TC Lyon',
        ]);

        $result = $this->service->parseAnnonce($raw);

        $this->assertNotNull($result);
        $this->assertSame('987654321', $result['siren']);
        $this->assertSame('modification', $result['type_annonce']);
        $this->assertSame('Changement de gérant', $result['sous_type']);
    }

    /** @test */
    public function test_parse_annonce_bodacc_b_radiation_retourne_radiation(): void
    {
        $raw = $this->makeRecord([
            'registre'     => 'RCS MARSEILLE 111222333',
            'denomination' => 'BOUTIQUE SNC',
            'familleavis'  => 'Radiations',
            'typeavis'     => 'Radiation',
            'dateparution' => '2025-06-01',
        ]);

        $result = $this->service->parseAnnonce($raw);

        $this->assertNotNull($result);
        $this->assertSame('111222333', $result['siren']);
        $this->assertSame('radiation', $result['type_annonce']);
    }

    /** @test */
    public function test_parse_annonce_sans_siren_retourne_null(): void
    {
        $raw = $this->makeRecord([
            'denomination' => 'SANS SIREN',
            'familleavis'  => 'Ventes et cessions',
            'dateparution' => '2025-01-01',
        ]);

        $result = $this->service->parseAnnonce($raw);

        $this->assertNull($result);
    }

    /** @test */
    public function test_parse_annonce_famille_inconnue_retourne_null(): void
    {
        $raw = $this->makeRecord([
            'registre'     => 'RCS PARIS 444555666',
            'familleavis'  => 'Procédures collectives', // Hors périmètre
            'dateparution' => '2025-01-01',
        ]);

        $result = $this->service->parseAnnonce($raw);

        $this->assertNull($result);
    }

    /** @test */
    public function test_parse_annonce_tronque_denomination_trop_longue(): void
    {
        $raw = $this->makeRecord([
            'registre'     => 'RCS PARIS 123456789',
            'denomination' => str_repeat('X', 300), // > 255 caractères
            'familleavis'  => 'Ventes et cessions',
            'dateparution' => '2025-01-01',
        ]);

        $result = $this->service->parseAnnonce($raw);

        $this->assertNotNull($result);
        $this->assertSame(255, strlen($result['raison_sociale']));
    }

    // =========================================================================
    // upsertAnnonce
    // =========================================================================

    /** @test */
    public function test_upsert_annonce_cree_enregistrement(): void
    {
        $parsed = $this->makeParsed('123456789', 'cession_fonds', '2025-01-15');

        $this->service->upsertAnnonce($parsed);

        $this->assertDatabaseHas('bodacc_scan_2025', [
            'siren'            => '123456789',
            'type_annonce'     => 'cession_fonds',
            'date_publication' => '2025-01-15',
            'raison_sociale'   => 'TEST SARL',
        ]);
    }

    /** @test */
    public function test_upsert_annonce_ne_cree_pas_de_doublon(): void
    {
        $parsed = $this->makeParsed('999888777', 'modification', '2025-02-10');

        // Insérer deux fois la même clé unique
        $this->service->upsertAnnonce($parsed);
        $this->service->upsertAnnonce($parsed);

        $this->assertDatabaseCount('bodacc_scan_2025', 1);
    }

    /** @test */
    public function test_upsert_annonce_cles_differentes_cree_plusieurs_lignes(): void
    {
        // Même SIREN, types différents
        $this->service->upsertAnnonce($this->makeParsed('111111111', 'cession_fonds', '2025-01-01'));
        $this->service->upsertAnnonce($this->makeParsed('111111111', 'modification', '2025-01-01'));

        $this->assertDatabaseCount('bodacc_scan_2025', 2);
    }

    // =========================================================================
    // resumeFrom / saveCheckpoint
    // =========================================================================

    /** @test */
    public function test_resume_from_retourne_1_sans_checkpoint(): void
    {
        // Forcer l'année courante via reflection
        $this->setCurrentYear(2025);

        $page = $this->service->resumeFrom('bodacc_a');

        $this->assertSame(1, $page);
    }

    /** @test */
    public function test_resume_from_retourne_page_suivante_apres_checkpoint(): void
    {
        $this->setCurrentYear(2025);

        BodaccScanJob::create([
            'scan_year'           => 2025,
            'type_annonce'        => 'bodacc_a',
            'status'              => 'running',
            'last_page_processed' => 5,
        ]);

        $page = $this->service->resumeFrom('bodacc_a');

        $this->assertSame(6, $page);
    }

    /** @test */
    public function test_resume_from_ignore_les_jobs_done(): void
    {
        $this->setCurrentYear(2025);

        BodaccScanJob::create([
            'scan_year'           => 2025,
            'type_annonce'        => 'bodacc_b_rad',
            'status'              => 'done',
            'last_page_processed' => 42,
        ]);

        // Un job 'done' ne doit pas être repris → retourne 1 (nouveau scan)
        $page = $this->service->resumeFrom('bodacc_b_rad');

        $this->assertSame(1, $page);
    }

    /** @test */
    public function test_save_checkpoint_met_a_jour_last_page(): void
    {
        $this->setCurrentYear(2025);

        BodaccScanJob::create([
            'scan_year'           => 2025,
            'type_annonce'        => 'bodacc_b_modif',
            'status'              => 'running',
            'last_page_processed' => 0,
        ]);

        $this->service->saveCheckpoint('bodacc_b_modif', 7);

        $this->assertDatabaseHas('bodacc_scan_jobs', [
            'scan_year'           => 2025,
            'type_annonce'        => 'bodacc_b_modif',
            'last_page_processed' => 7,
        ]);
    }

    // =========================================================================
    // enrichWithSirene
    // =========================================================================

    /** @test */
    public function test_enrich_with_sirene_ne_rappelle_pas_si_enriched_at_present(): void
    {
        BodaccScan2025::create($this->makeParsed('555666777', 'cession_fonds', '2025-01-01') + [
            'enriched_at' => now(),
        ]);

        // InseeService ne doit PAS être appelé
        $this->inseeService->shouldNotReceive('fetch');
        $this->inseeConnector->shouldNotReceive('send');

        $this->service->enrichWithSirene('555666777');

        // Pas d'exception → test passe
        $this->assertTrue(true);
    }

    /** @test */
    public function test_enrich_with_sirene_met_a_jour_les_champs_et_enriched_at(): void
    {
        BodaccScan2025::create($this->makeParsed('123456789', 'cession_fonds', '2025-02-01'));

        $dto = new InseeDto(
            siren:        '123456789',
            name:         'TEST SA',
            activity:     '62.01Z',
            effectifs:    5,
            categorie:    'PME',
            creationDate: '2020-06-15',
            address:      null,
            status:       'O',
            apeLabel:     'Programmation informatique',
        );

        $rawData = [
            'uniteLegale' => [
                'siren'                        => '123456789',
                'trancheEffectifsUniteLegale'  => '11',
                'dateCreationUniteLegale'      => '2020-06-15',
                'periodesUniteLegale'          => [
                    [
                        'activitePrincipaleUniteLegale'   => '62.01Z',
                        'categorieJuridiqueUniteLegale'   => '5710',
                    ],
                ],
            ],
        ];

        $mockSaloonResponse = Mockery::mock(\Saloon\Http\Response::class);
        $mockSaloonResponse->shouldReceive('json')->andReturn($rawData);

        $this->inseeService->shouldReceive('fetch')
            ->once()
            ->with('123456789')
            ->andReturn($dto);

        $this->inseeConnector->shouldReceive('send')
            ->once()
            ->andReturn($mockSaloonResponse);

        $this->service->enrichWithSirene('123456789');

        $record = BodaccScan2025::where('siren', '123456789')->first();

        $this->assertNotNull($record->enriched_at);
        $this->assertSame('62.01Z', $record->code_naf);
        $this->assertSame('11', $record->tranche_effectif);
        $this->assertSame('5710', $record->forme_juridique);
        $this->assertSame('2020-06-15', $record->date_creation_entreprise?->format('Y-m-d'));
        $this->assertNotNull($record->sirene_raw);
    }

    /** @test */
    public function test_enrich_with_sirene_enrichit_toutes_les_lignes_du_siren(): void
    {
        // Même SIREN, deux types d'annonces différents
        BodaccScan2025::create($this->makeParsed('777888999', 'cession_fonds', '2025-01-10'));
        BodaccScan2025::create($this->makeParsed('777888999', 'modification', '2025-02-20'));

        $dto             = $this->makeFakeInseeDto('777888999');
        $mockResponse    = $this->makeFakeSaloonResponse();

        $this->inseeService->shouldReceive('fetch')->once()->andReturn($dto);
        $this->inseeConnector->shouldReceive('send')->once()->andReturn($mockResponse);

        $this->service->enrichWithSirene('777888999');

        $enriched = BodaccScan2025::where('siren', '777888999')
            ->whereNotNull('enriched_at')
            ->count();

        $this->assertSame(2, $enriched);
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    private function makeRecord(array $fields): array
    {
        return [
            'recordid'  => 'test-' . uniqid(),
            'fields'    => $fields,
            'datasetid' => 'annonces-commerciales',
        ];
    }

    private function makeParsed(string $siren, string $typeAnnonce, string $datePublication): array
    {
        return [
            'siren'                    => $siren,
            'raison_sociale'           => 'TEST SARL',
            'type_annonce'             => $typeAnnonce,
            'sous_type'                => null,
            'date_publication'         => $datePublication,
            'numero_annonce'           => null,
            'tribunal'                 => null,
            'code_naf'                 => null,
            'tranche_effectif'         => null,
            'adresse_siege'            => null,
            'code_postal'              => null,
            'forme_juridique'          => null,
            'date_creation_entreprise' => null,
            'bodacc_raw'               => null,
            'source'                   => 'bodacc_2025',
        ];
    }

    private function makeFakeInseeDto(string $siren): InseeDto
    {
        return new InseeDto(
            siren:        $siren,
            name:         'FAKE SA',
            activity:     '47.11Z',
            effectifs:    10,
            categorie:    null,
            creationDate: '2018-01-01',
            address:      null,
            status:       'O',
            apeLabel:     null,
        );
    }

    private function makeFakeSaloonResponse(): MockInterface
    {
        $response = Mockery::mock(\Saloon\Http\Response::class);
        $response->shouldReceive('json')->andReturn([
            'uniteLegale' => [
                'siren'                       => 'dummy',
                'trancheEffectifsUniteLegale' => '21',
                'dateCreationUniteLegale'     => '2018-01-01',
                'periodesUniteLegale'         => [[
                    'activitePrincipaleUniteLegale' => '47.11Z',
                    'categorieJuridiqueUniteLegale' => '5499',
                ]],
            ],
        ]);
        return $response;
    }

    /** Injecte currentYear via reflection (propriété privée) */
    private function setCurrentYear(int $year): void
    {
        $ref = new \ReflectionProperty(BodaccScanService::class, 'currentYear');
        $ref->setAccessible(true);
        $ref->setValue($this->service, $year);
    }
}
