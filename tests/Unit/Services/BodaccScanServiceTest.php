<?php

namespace Tests\Unit\Services;

use App\DTO\Insee\InseeDto;
use App\Http\Integrations\Bodacc\BodaccScanConnector;
use App\Http\Integrations\Insee\InseeConnector;
use App\Models\BodaccScan2025;
use App\Models\BodaccScanJob;
use App\Services\BodaccScanService;
use App\Services\Insee\InseeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use Mockery\MockInterface;
use Tests\Support\BodaccPayload;
use Tests\TestCase;

/**
 * `BodaccScanService` remplit `bodacc_scan` (1,3 M de lignes), donc les Modules Vendeur et
 * Cessions. Ses trois incidents connus — enrichissement figé sur un 429, `--resume` devenu
 * no-op, `--refresh` qui rembobinait le checkpoint — sont décrits dans
 * `app/Services/CLAUDE.md` §17 et §18 ; ce fichier les fige.
 *
 * ⚠️ Les payloads viennent de `Tests\Support\BodaccPayload`, calqué sur la donnée réelle. Des
 * fixtures inventées ont rendu ce fichier inutile pendant des mois — voir `tests/CLAUDE.md` §2.
 */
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
    // Garde sur les fixtures elles-mêmes
    // =========================================================================

    /**
     * Le `familleavis` des payloads doit être une clé RÉELLE de `FAMILLE_TO_ENUM`.
     *
     * ⚠️ C'est ce contrôle qui manquait : les anciennes fixtures posaient le libellé
     * (« Ventes et cessions ») là où l'API envoie le code (`vente`), donc `parseAnnonce()`
     * rendait `null` et les assertions tombaient sans que la cause soit lisible.
     */
    public function test_les_fixtures_utilisent_les_codes_familleavis_reels(): void
    {
        $codes = array_keys(BodaccScanService::FAMILLE_TO_ENUM);

        foreach ([BodaccPayload::champsCession(), BodaccPayload::champsModification(), BodaccPayload::champsRadiation()] as $champs) {
            $this->assertContains($champs['familleavis'], $codes, sprintf(
                'La fixture pose familleavis=« %s », inconnu de FAMILLE_TO_ENUM (%s).',
                $champs['familleavis'],
                implode(', ', $codes)
            ));
        }

        $this->assertSame(
            array_values(BodaccScanService::SCAN_TYPES),
            $codes,
            'SCAN_TYPES et FAMILLE_TO_ENUM ont divergé — un type scanné qui ne se traduit pas est perdu en silence.'
        );
    }

    // =========================================================================
    // parseAnnonce
    // =========================================================================

    public function test_parse_annonce_vente_retourne_cession_fonds(): void
    {
        $result = $this->service->parseAnnonce(BodaccPayload::cession());

        $this->assertNotNull($result);
        $this->assertSame('cession_fonds', $result['type_annonce']);
        $this->assertSame('2025-12-31', $result['date_publication']);
        $this->assertSame('20000', $result['code_postal']);
        $this->assertSame("Greffe du Tribunal de Commerce d'Ajaccio", $result['tribunal']);
        // ⚠️ Le SIREN d'une cession est celui de l'ACHETEUR : `registre` le place en tête
        //    (`CLAUDE.md` §8.3).
        $this->assertSame('442896270', $result['siren']);
    }

    public function test_parse_annonce_extrait_le_prix_et_l_acquereur_de_la_cession(): void
    {
        $result = $this->service->parseAnnonce(BodaccPayload::cession());

        $this->assertSame(80000, $result['prix_cession']);
        $this->assertSame('442896270', $result['siren_acheteur']);
        $this->assertSame('PAQUEBOT', $result['nom_acheteur']);
        $this->assertSame("Achat d'un fonds par une personne morale (insertion provisoire)", $result['categorie_vente']);
    }

    public function test_parse_annonce_modification_et_radiation(): void
    {
        $modification = $this->service->parseAnnonce(BodaccPayload::modification());
        $this->assertSame('modification', $modification['type_annonce']);
        $this->assertSame('518018734', $modification['siren']);

        $radiation = $this->service->parseAnnonce(BodaccPayload::radiation());
        $this->assertSame('radiation', $radiation['type_annonce']);
        $this->assertSame('983260696', $radiation['siren']);
    }

    /**
     * ⚠️ DÉFAUT FIGÉ, non corrigé — `parseAnnonce()` lit `denomination` / `nomprenom`, or l'API
     * envoie `commercant`. Mesuré sur `scan_year = 2025` : 0 payload porte `denomination`,
     * 279 573 portent `commercant`, et **99,8 % des lignes ont une `raison_sociale` vide**.
     * `RebuildVendeurPotentielsCommand` compense déjà en aval (`CLAUDE.md` §8.5).
     */
    public function test_la_raison_sociale_reste_vide_sur_un_payload_reel(): void
    {
        $result = $this->service->parseAnnonce(BodaccPayload::cession());

        $this->assertNull($result['raison_sociale']);
    }

    /** L'adresse se réduit au code postal et à la ville : les clés de voie n'existent pas au premier niveau. */
    public function test_l_adresse_se_reduit_au_code_postal_et_a_la_ville(): void
    {
        $result = $this->service->parseAnnonce(BodaccPayload::cession());

        $this->assertSame('20000 Ajaccio', $result['adresse_siege']);
    }

    public function test_parse_annonce_sans_siren_retourne_null(): void
    {
        $this->assertNull($this->service->parseAnnonce(
            BodaccPayload::cession(['registre' => ''])
        ));
    }

    public function test_parse_annonce_famille_hors_perimetre_retourne_null(): void
    {
        // Les procédures collectives sont servies par `bodacc:scan`, pas par ce scan.
        $this->assertNull($this->service->parseAnnonce(
            BodaccPayload::cession(['familleavis' => 'procedure_collective'])
        ));
    }

    public function test_parse_annonce_sans_date_retourne_null(): void
    {
        $champs = BodaccPayload::champsCession();
        unset($champs['dateparution']);

        $this->assertNull($this->service->parseAnnonce(BodaccPayload::record($champs)));
    }

    /**
     * ⚠️ `code_naf` est un `varchar(6)` et MySQL tourne en mode strict : une valeur trop longue
     * est REJETÉE, pas tronquée. `toCanonical()` rend inchangée toute chaîne qui n'est pas un
     * code — d'où le `truncate()` par-dessus (`app/Services/CLAUDE.md` §17bis).
     */
    public function test_un_code_naf_non_conforme_est_tronque_a_six_caracteres(): void
    {
        $result = $this->service->parseAnnonce(BodaccPayload::cession([
            'activiteprincipaleetablissement' => 'NON RENSEIGNÉ',
        ]));

        $this->assertSame(6, mb_strlen($result['code_naf']));
    }

    public function test_un_code_naf_reel_est_canonicalise(): void
    {
        $result = $this->service->parseAnnonce(BodaccPayload::cession([
            'activiteprincipaleetablissement' => '6201Z',
        ]));

        $this->assertSame('62.01Z', $result['code_naf']);
    }

    // =========================================================================
    // upsertAnnonce
    // =========================================================================

    public function test_upsert_annonce_cree_l_enregistrement(): void
    {
        $this->service->upsertAnnonce($this->parsed('123456789', 'cession_fonds', '2025-01-15'));

        $this->assertDatabaseHas('bodacc_scan', [
            'siren'            => '123456789',
            'type_annonce'     => 'cession_fonds',
            'date_publication' => '2025-01-15',
        ]);
    }

    /** La clé unique est `(siren, type_annonce, date_publication, scan_year)`. */
    public function test_upsert_annonce_ne_cree_pas_de_doublon(): void
    {
        $parsed = $this->parsed('999888777', 'modification', '2025-02-10');

        $this->service->upsertAnnonce($parsed);
        $this->service->upsertAnnonce($parsed);

        $this->assertDatabaseCount('bodacc_scan', 1);
    }

    public function test_upsert_annonce_distingue_les_types_pour_un_meme_siren(): void
    {
        $this->service->upsertAnnonce($this->parsed('111111111', 'cession_fonds', '2025-01-01'));
        $this->service->upsertAnnonce($this->parsed('111111111', 'modification', '2025-01-01'));

        $this->assertDatabaseCount('bodacc_scan', 2);
    }

    // =========================================================================
    // resumeFrom / saveCheckpoint — encodage `month * 1000 + page`
    // =========================================================================

    /**
     * ⚠️ C'est ce décodage qui décide de ce que le cron scanne. Le gel du 14/08/2026 vient de là :
     * `--resume` sautait les jobs `done` et scannait ZÉRO page en affichant « success ».
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('checkpoints')]
    public function test_le_checkpoint_se_decode_en_mois_et_page(int $encode, int $mois, int $page): void
    {
        $this->setCurrentYear(2025);
        $this->job('bodacc_a', 'running', $encode);

        $this->assertSame(['month' => $mois, 'page' => $page], $this->service->resumeFrom('bodacc_a'));
    }

    /** @return array<string, array{0: int, 1: int, 2: int}> */
    public static function checkpoints(): array
    {
        return [
            'rien de fait'          => [0, 1, 1],
            'mois 1 page 5 traitee' => [1005, 1, 6],
            'mois 2 a demarrer'     => [2000, 2, 1],
            'mois 12 page 3'        => [12003, 12, 4],
        ];
    }

    public function test_resume_from_repart_de_zero_sans_job(): void
    {
        $this->setCurrentYear(2025);

        $this->assertSame(['month' => 1, 'page' => 1], $this->service->resumeFrom('bodacc_a'));
    }

    /**
     * ⚠️ Un job `done` n'est PAS repris — c'est voulu, et c'est exactement ce qui rendait le cron
     * quotidien silencieusement inutile une fois l'année terminée. Le correctif vit ailleurs
     * (`--refresh=2`), pas ici : ce test fige la règle pour qu'on la voie.
     */
    public function test_un_job_done_n_est_pas_repris(): void
    {
        $this->setCurrentYear(2025);
        $this->job('bodacc_b_rad', 'done', 42);

        $this->assertSame(['month' => 1, 'page' => 1], $this->service->resumeFrom('bodacc_b_rad'));
    }

    public function test_save_checkpoint_encode_le_mois_et_la_page(): void
    {
        $this->setCurrentYear(2025);
        $this->job('bodacc_b_modif', 'running', 0);

        $this->service->saveCheckpoint('bodacc_b_modif', 7, 3);

        $this->assertDatabaseHas('bodacc_scan_jobs', [
            'scan_year'           => 2025,
            'type_annonce'        => 'bodacc_b_modif',
            'last_page_processed' => 7003,
        ]);
    }

    // =========================================================================
    // enrichWithSirene — le garde-fou des 480 076 lignes
    // =========================================================================

    public function test_enrich_with_sirene_ne_rappelle_pas_si_deja_enrichi(): void
    {
        BodaccScan2025::create($this->parsed('555666777', 'cession_fonds', '2025-01-01') + ['enriched_at' => now()]);

        $this->inseeService->shouldNotReceive('fetch');
        $this->inseeConnector->shouldNotReceive('send');

        $this->service->enrichWithSirene('555666777');

        $this->assertTrue(true, 'Aucun appel réseau ne doit partir pour une ligne déjà enrichie.');
    }

    public function test_enrich_with_sirene_remplit_les_champs_et_pose_enriched_at(): void
    {
        BodaccScan2025::create($this->parsed('123456789', 'cession_fonds', '2025-02-01'));

        $this->attendUnAppelSirene('123456789', 200);

        $this->service->enrichWithSirene('123456789');

        $record = BodaccScan2025::where('siren', '123456789')->first();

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
     * **480 076 lignes** de 2022-2023 (`app/Services/CLAUDE.md` §17).
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('statutsTransitoires')]
    public function test_une_reponse_transitoire_ne_marque_jamais_la_ligne(int $statut): void
    {
        BodaccScan2025::create($this->parsed('222333444', 'modification', '2025-03-01'));

        $this->attendUnAppelSirene('222333444', $statut);

        $this->service->enrichWithSirene('222333444');

        $record = BodaccScan2025::where('siren', '222333444')->first();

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
        BodaccScan2025::create($this->parsed('333444555', 'modification', '2025-03-01'));

        $this->attendUnAppelSirene('333444555', 404);

        $this->service->enrichWithSirene('333444555');

        $this->assertNotNull(BodaccScan2025::where('siren', '333444555')->first()->enriched_at);
    }

    public function test_enrich_with_sirene_traite_toutes_les_lignes_du_siren(): void
    {
        BodaccScan2025::create($this->parsed('777888999', 'cession_fonds', '2025-01-10'));
        BodaccScan2025::create($this->parsed('777888999', 'modification', '2025-02-20'));

        $this->attendUnAppelSirene('777888999', 200);

        $this->service->enrichWithSirene('777888999');

        $this->assertSame(2, BodaccScan2025::where('siren', '777888999')->whereNotNull('enriched_at')->count());
    }

    /**
     * L'enrichissement est scopé à l'année : une ligne d'une autre année n'est pas touchée.
     *
     * ⚠️ Lu en direct, pas via `BodaccScan2025` : ce modèle porte un global scope
     * `where('scan_year', 2025)` qui masque silencieusement les autres années — une assertion
     * passée par lui « prouverait » l'absence d'une ligne qui existe.
     */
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
            'siren'            => $siren,
            'type_annonce'     => $typeAnnonce,
            'date_publication' => $datePublication,
            'scan_year'        => $scanYear,
            'source'           => 'bodacc_' . $scanYear,
        ];
    }

    private function job(string $type, string $status, int $lastPage): void
    {
        BodaccScanJob::create([
            'scan_year'           => 2025,
            'type_annonce'        => $type,
            'status'              => $status,
            'last_page_processed' => $lastPage,
        ]);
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
                'siren'                       => $siren,
                'trancheEffectifsUniteLegale' => '21',
                'dateCreationUniteLegale'     => '2018-01-01',
                'periodesUniteLegale'         => [[
                    'activitePrincipaleUniteLegale' => '47.11Z',
                    'categorieJuridiqueUniteLegale' => '5499',
                ]],
            ],
        ] : ['message' => 'erreur', 'http_status_code' => $statut]);

        $this->inseeService->shouldReceive('fetch')->once()->with($siren)->andReturn(new InseeDto(
            siren:        $siren,
            name:         'FAKE SA',
            activity:     '47.11Z',
            effectifs:    10,
            categorie:    null,
            creationDate: '2018-01-01',
            address:      null,
            status:       'O',
            apeLabel:     null,
        ));

        $this->inseeConnector->shouldReceive('send')->once()->andReturn($response);
    }

    /** `currentYear` est privée — le service la pose lui-même pendant un scan. */
    private function setCurrentYear(int $year): void
    {
        $ref = new \ReflectionProperty(BodaccScanService::class, 'currentYear');
        $ref->setAccessible(true);
        $ref->setValue($this->service, $year);
    }
}
