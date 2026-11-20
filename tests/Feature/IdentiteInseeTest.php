<?php

namespace Tests\Feature;

use App\Http\Integrations\Insee\GetInseeSirene;
use App\Models\Company;
use App\Models\User;
use App\Services\Company\CompanySynchronizer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\TestCase;

/**
 * Fige la création d'une entreprise depuis l'INSEE et son ré-ajout au suivi, avant que D5
 * (#192) ne corrige ces deux chemins. Aucun appel réseau : Saloon est simulé par `MockClient`.
 */
class IdentiteInseeTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        MockClient::destroyGlobal();

        parent::tearDown();
    }

    /** Réponse `GET /siren/{siren}` de l'API SIRENE, réduite à une partie des clés que lit `InseeDto::fromApi()`. */
    private function reponseInsee(string $siren): array
    {
        return [
            'uniteLegale' => [
                'siren' => $siren,
                'statutDiffusionUniteLegale' => 'O',
                'periodesUniteLegale' => [[
                    'denominationUniteLegale' => 'EPICERIE DU PORT',
                    'activitePrincipaleUniteLegale' => '47.11Z',
                    'nomenclatureActivitePrincipaleUniteLegale' => 'NAFRev2',
                    'adresseEtablissement' => [
                        'numeroVoieEtablissement' => '12',
                        'typeVoieEtablissement' => 'RUE',
                        'libelleVoieEtablissement' => 'DES QUAIS',
                        'codePostalEtablissement' => '13002',
                        'libelleCommuneEtablissement' => 'MARSEILLE',
                    ],
                ]],
            ],
        ];
    }

    /** Seul l'INSEE est simulé : un appel au BODACC, que la synchronisation ne fait plus (ADR-012), lèverait une erreur. */
    private function simulerApis(MockResponse $insee): void
    {
        MockClient::global([
            GetInseeSirene::class => $insee,
        ]);
    }

    public function test_une_reponse_insee_200_cree_l_entreprise(): void
    {
        $this->simulerApis(MockResponse::make($this->reponseInsee('552100554'), 200));

        app(CompanySynchronizer::class)->sync('552100554');

        $company = Company::where('siren', '552100554')->firstOrFail();
        $this->assertSame('EPICERIE DU PORT', $company->name);
        $this->assertSame('12 RUE DES QUAIS, 13002, MARSEILLE', $company->address);
        $this->assertSame('13002', $company->postal_code);
        $this->assertSame('47.11Z', $company->naf_code);
    }

    public function test_une_reponse_insee_hors_2xx_cree_aujourd_hui_une_ligne_sans_siren(): void
    {
        $this->simulerApis(MockResponse::make(['message' => 'Not Found'], 404));

        app(CompanySynchronizer::class)->sync('552100554');

        // Défaut corrigé par D5 (#192).
        $this->assertDatabaseHas('companies', ['siren' => '']);
        $this->assertDatabaseMissing('companies', ['siren' => '552100554']);
    }

    public function test_ajouter_un_siren_rend_l_etat_par_defaut_de_la_table(): void
    {
        Queue::fake();

        $response = $this->actingAs(User::factory()->create())
            ->postJson('/api/lookup/add', ['siren' => '552100554']);

        // L'état de procédure n'est plus posé à l'ajout (ADR-012) : la réponse relit les valeurs par défaut.
        $response->assertOk()
            ->assertJsonPath('company.health_status', 'unknown')
            ->assertJsonPath('company.is_target', false);
    }

    public function test_re_ajouter_un_siren_supprime_echoue_aujourd_hui(): void
    {
        Queue::fake();
        Company::factory()->create(['siren' => '552100554'])->delete();

        $response = $this->actingAs(User::factory()->create())
            ->postJson('/api/lookup/add', ['siren' => '552100554']);

        // Défaut corrigé par D5 (#192). Le message de la réponse dépend de APP_DEBUG : on fige la cause.
        $response->assertStatus(500);
        $this->assertInstanceOf(UniqueConstraintViolationException::class, $response->exception);
        $this->assertSame(1, Company::withTrashed()->where('siren', '552100554')->count());
        $this->assertSoftDeleted('companies', ['siren' => '552100554']);
    }
}
