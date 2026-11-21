<?php

namespace Tests\Unit\Services;

use App\Exceptions\InpiAuthException;
use App\Http\Integrations\Inpi\Requests\CheckBilansRequest;
use App\Http\Integrations\Inpi\Requests\GetCompanyRequest;
use App\Models\Company;
use App\Models\CompanyOfficer;
use App\Services\InpiEnrichmentService;
use App\Support\RoleDirigeant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\TestCase;

class InpiEnrichmentServiceTest extends TestCase
{
    use RefreshDatabase;

    private InpiEnrichmentService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new InpiEnrichmentService;
    }

    // =========================================================================
    // getToken()
    // =========================================================================

    public function test_get_token_retourne_le_token_et_le_met_en_cache(): void
    {
        Http::fake([
            '*/api/sso/login' => Http::response(['token' => 'jwt_test_token_123'], 200),
        ]);

        $token = $this->service->getToken();

        $this->assertSame('jwt_test_token_123', $token);
        $this->assertSame('jwt_test_token_123', Cache::get('inpi_jwt_token'));
    }

    public function test_get_token_leve_inpi_auth_exception_si_login_echoue(): void
    {
        Http::fake([
            '*/api/sso/login' => Http::response(['error' => 'Unauthorized'], 401),
        ]);

        $this->expectException(InpiAuthException::class);
        $this->service->getToken();
    }

    public function test_get_token_utilise_le_cache_et_ne_rappelle_pas_l_api(): void
    {
        Cache::put('inpi_jwt_token', 'cached_token_xyz', 82800);

        Http::fake(); // Aucune requête ne doit partir

        $token = $this->service->getToken();

        $this->assertSame('cached_token_xyz', $token);
        Http::assertNothingSent();
    }

    // =========================================================================
    // parseCompanyData() — Personne Morale
    // =========================================================================

    public function test_parse_company_data_extrait_les_donnees_personne_morale(): void
    {
        $raw = $this->buildPayloadPersonneMorale(
            capital: 10000,
            devise: 'EUR',
            formeJuridique: '5499',
            nbEtablissements: 2,
            nbRepresentants: 1,
            nomDirigeant: 'DUPONT',
            prenoms: ['Jean'],
            roleCode: '50',
            dateNaissance: '1975-04'
        );

        $parsed = $this->service->parseCompanyData($raw);

        $this->assertSame(10000, $parsed['capital_social']);
        $this->assertSame('EUR', $parsed['devise_capital']);
        $this->assertSame('5499', $parsed['forme_juridique_inpi']);
        $this->assertSame(2, $parsed['nb_etablissements']);
        $this->assertSame(1, $parsed['nb_representants']);
        $this->assertSame('Jean DUPONT', $parsed['nom_dirigeant']);
        $this->assertSame('Gérant', $parsed['fonction_dirigeant']);
        $this->assertSame('1975-04', $parsed['date_naissance_dirigeant']);
    }

    public function test_parse_company_data_extrait_les_donnees_personne_physique(): void
    {
        $raw = $this->buildPayloadPersonnePhysique(
            nom: 'MARTIN',
            prenoms: ['Marie', 'Claire'],
            dateNaissance: '1982-11-08'
        );

        $parsed = $this->service->parseCompanyData($raw);

        $this->assertSame('Marie Claire MARTIN', $parsed['nom_dirigeant']);
        $this->assertSame('Entrepreneur individuel', $parsed['fonction_dirigeant']);
        $this->assertSame('1982-11-08', $parsed['date_naissance_dirigeant']);
        $this->assertNull($parsed['capital_social']);
    }

    public function test_parse_company_data_retourne_null_pour_capital_zero(): void
    {
        $raw = $this->buildPayloadPersonneMorale(capital: 0);

        $parsed = $this->service->parseCompanyData($raw);

        $this->assertNull($parsed['capital_social']);
    }

    public function test_parse_company_data_gere_payload_vide(): void
    {
        $parsed = $this->service->parseCompanyData([]);

        $this->assertNull($parsed['capital_social']);
        $this->assertSame('EUR', $parsed['devise_capital']);
        $this->assertNull($parsed['nom_dirigeant']);
        $this->assertNull($parsed['fonction_dirigeant']);
    }

    // =========================================================================
    // mapRoleCode()
    // =========================================================================

    public function test_map_role_code_retourne_les_libelles_corrects(): void
    {
        $this->assertSame('Président', $this->service->mapRoleCode('30'));
        $this->assertSame('Directeur Général', $this->service->mapRoleCode('40'));
        $this->assertSame('Gérant', $this->service->mapRoleCode('50'));
        $this->assertSame('Administrateur', $this->service->mapRoleCode('60'));
        $this->assertSame('Président du CA', $this->service->mapRoleCode('66'));
        $this->assertSame('Gérant', $this->service->mapRoleCode('67'));
        $this->assertSame('Dirigeant', $this->service->mapRoleCode('99'));
    }

    // =========================================================================
    // getCompanyData()
    // =========================================================================

    public function test_get_company_data_retourne_null_si_404(): void
    {
        Cache::put('inpi_jwt_token', 'fake_token', 82800);

        // ⚠️ `Http::fake()` n'intercepte PAS Saloon : les endpoints de données passent par
        //    `InpiConnector`, seul `getToken()` utilise `Http::`.
        MockClient::global([GetCompanyRequest::class => MockResponse::make([], 404)]);

        $result = $this->service->getCompanyData('123456789');

        $this->assertNull($result);
    }

    public function test_get_company_data_retourne_le_payload_si_200(): void
    {
        Cache::put('inpi_jwt_token', 'fake_token', 82800);

        $payload = ['siren' => '123456789', 'formality' => ['content' => ['natureCreation' => ['formeJuridique' => '5499']]]];
        MockClient::global([GetCompanyRequest::class => MockResponse::make($payload, 200)]);

        $result = $this->service->getCompanyData('123456789');

        $this->assertSame($payload, $result);
    }

    // =========================================================================
    // enrichSiren() — dry-run
    // =========================================================================

    public function test_enrich_siren_dry_run_ne_modifie_pas_la_base(): void
    {
        // Insérer un enregistrement en base
        DB::table('bodacc_scan')->insert([
            'scan_year' => 2025,
            'siren' => '123456789',
            'type_annonce' => 'modification',
            'date_publication' => '2025-01-15',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Cache::put('inpi_jwt_token', 'fake_token', 82800);

        $payload = $this->buildPayloadPersonneMorale(capital: 5000, nomDirigeant: 'DURAND', prenoms: ['Paul'], roleCode: '30');
        MockClient::global([
            GetCompanyRequest::class => MockResponse::make($payload, 200),
            CheckBilansRequest::class => MockResponse::make(['bilans' => []], 200),
        ]);

        $result = $this->service->enrichSiren('123456789', false, true);

        $this->assertTrue($result['capital']);
        $this->assertTrue($result['dirigeant']);

        // Rien ne doit avoir été écrit en base
        $row = DB::table('bodacc_scan')->where('siren', '123456789')->first();
        $this->assertNull($row->inpi_enriched_at);
    }

    public function test_enrich_siren_skippe_si_deja_enrichi(): void
    {
        DB::table('bodacc_scan')->insert([
            'scan_year' => 2025,
            'siren' => '987654321',
            'type_annonce' => 'radiation',
            'date_publication' => '2025-02-01',
            'inpi_enriched_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Http::fake(); // Aucune requête ne doit partir

        $result = $this->service->enrichSiren('987654321');

        $this->assertTrue($result['skipped']);
        Http::assertNothingSent();
    }

    // =========================================================================
    // enrichCompany() — dirigeant écrit dans company_officers
    // =========================================================================

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesInpi')]
    public function test_enrich_company_ecrit_le_dirigeant_sans_date_de_naissance_aujourd_hui(string $code, string $role): void
    {
        $company = Company::factory()->create(['inpi_enriched_at' => null]);

        Cache::put('inpi_jwt_token', 'fake_token', 82800);

        $payload = $this->buildPayloadPersonneMorale(nomDirigeant: 'DUPONT', prenoms: ['Jean'], roleCode: $code, dateNaissance: '1975-04');
        MockClient::global([
            GetCompanyRequest::class => MockResponse::make($payload, 200),
            CheckBilansRequest::class => MockResponse::make(['bilans' => []], 200),
        ]);

        $result = $this->service->enrichCompany($company);

        $this->assertNull($result['error']);
        $this->assertTrue($result['dirigeant']);

        $dirigeant = CompanyOfficer::where('company_id', $company->id)->where('source', 'inpi')->sole();

        $this->assertSame('Jean DUPONT', $dirigeant->name);
        // Défaut corrigé par D3 (#194).
        $this->assertSame($role, $dirigeant->role);
        $this->assertNull($dirigeant->birth_date);
    }

    public function test_enrich_company_n_ecrit_que_le_code_inpi_de_la_forme_juridique(): void
    {
        $company = Company::factory()->create(['inpi_enriched_at' => null, 'legal_form' => null]);

        Cache::put('inpi_jwt_token', 'fake_token', 82800);

        MockClient::global([
            GetCompanyRequest::class => MockResponse::make($this->buildPayloadPersonneMorale(formeJuridique: '5710'), 200),
            CheckBilansRequest::class => MockResponse::make(['bilans' => []], 200),
        ]);

        $this->service->enrichCompany($company);

        // `legal_form` appartient au domaine de l'identité (ADR-013).
        $company->refresh();
        $this->assertSame('5710', $company->forme_juridique_inpi);
        $this->assertNull($company->legal_form);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function rolesInpi(): array
    {
        return [
            'code 30' => ['30', 'Président'],
            'code 40' => ['40', 'Directeur Général'],
            'code 53' => ['53', RoleDirigeant::FALLBACK],
            'code 73' => ['73', RoleDirigeant::FALLBACK],
        ];
    }

    // =========================================================================
    // Helpers de fixtures
    // =========================================================================

    private function buildPayloadPersonneMorale(
        int $capital = 10000,
        string $devise = 'EUR',
        string $formeJuridique = '5499',
        int $nbEtablissements = 1,
        int $nbRepresentants = 1,
        string $nomDirigeant = 'DUPONT',
        array $prenoms = ['Jean'],
        string $roleCode = '50',
        ?string $dateNaissance = null
    ): array {
        return [
            'siren' => '123456789',
            'nombreEtablissementsOuverts' => $nbEtablissements,
            'nombreRepresentantsActifs' => $nbRepresentants,
            'formality' => [
                'content' => [
                    // ⚠️ `parseCompanyData()` lit `content.natureCreation.formeJuridique` (payload
                    //    INPI v4). La fixture la posait à la racine de `formality` — elle décrivait
                    //    une structure que l'API n'envoie pas.
                    'natureCreation' => ['formeJuridique' => $formeJuridique],
                    'personneMorale' => [
                        'identite' => [
                            'description' => [
                                'montantCapital' => $capital,
                                'deviseCapital' => $devise,
                            ],
                        ],
                        'composition' => [
                            'pouvoirs' => [
                                [
                                    'individu' => [
                                        'descriptionPersonne' => [
                                            'nom' => $nomDirigeant,
                                            'prenoms' => $prenoms,
                                            'dateDeNaissance' => $dateNaissance,
                                        ],
                                    ],
                                    'roleEntreprise' => $roleCode,
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    private function buildPayloadPersonnePhysique(string $nom, array $prenoms = [], ?string $dateNaissance = null): array
    {
        return [
            'siren' => '111222333',
            'nombreEtablissementsOuverts' => 1,
            'nombreRepresentantsActifs' => 1,
            'formality' => [
                'formeJuridique' => '1000',
                'content' => [
                    'personnePhysique' => [
                        'identite' => [
                            'entrepreneur' => [
                                'descriptionPersonne' => [
                                    'nom' => $nom,
                                    'prenoms' => $prenoms,
                                    'dateDeNaissance' => $dateNaissance,
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
