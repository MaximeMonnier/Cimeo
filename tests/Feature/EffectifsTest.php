<?php

namespace Tests\Feature;

use App\Http\Integrations\Bodacc\GetBodaccAnnouncements;
use App\Http\Integrations\Insee\GetInseeSirene;
use App\Models\Company;
use App\Repository\CompanyRepository;
use App\Repository\VendeurRepository;
use App\Services\Company\CompanySynchronizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\TestCase;

/**
 * Fige l'effectif écrit depuis l'INSEE et le filtre « effectif maximum » des listes, avant que D4
 * (#195) ne les corrige. Aucun appel réseau : Saloon est simulé par `MockClient`.
 */
class EffectifsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        MockClient::destroyGlobal();

        parent::tearDown();
    }

    /** Réponse `GET /siren/{siren}` de l'API SIRENE ; la tranche n'est posée que si elle est donnée. */
    private function reponseInsee(string $siren, ?string $tranche): array
    {
        $uniteLegale = [
            'siren' => $siren,
            'statutDiffusionUniteLegale' => 'O',
            'periodesUniteLegale' => [[
                'denominationUniteLegale' => 'EPICERIE DU PORT',
                'activitePrincipaleUniteLegale' => '47.11Z',
            ]],
        ];

        if ($tranche !== null) {
            $uniteLegale['trancheEffectifsUniteLegale'] = $tranche;
        }

        return ['uniteLegale' => $uniteLegale];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('tranchesInsee')]
    public function test_la_tranche_insee_devient_aujourd_hui_l_effectif(?string $tranche, int $attendu): void
    {
        MockClient::global([
            GetInseeSirene::class => MockResponse::make($this->reponseInsee('552100554', $tranche), 200),
            GetBodaccAnnouncements::class => MockResponse::make(['results' => []], 200),
        ]);

        app(CompanySynchronizer::class)->sync('552100554');

        // Défaut corrigé par D4 (#195) : le code de tranche est casté en entier au lieu d'être
        // traduit en effectif ; seul le cas « tranche 12 » changera à coup sûr.
        $this->assertSame($attendu, Company::where('siren', '552100554')->firstOrFail()->effectifs);
    }

    /** @return array<string, array{0: ?string, 1: int}> */
    public static function tranchesInsee(): array
    {
        return [
            'tranche 12 (20 à 49 salariés)' => ['12', 12],
            'tranche NN (non employeuse)' => ['NN', 0],
            // `InseeDto::fromApi()` rend null, que `CompanyDto::from()` écrit 0.
            'tranche absente' => [null, 0],
        ];
    }

    public function test_effectifs_max_garde_aujourd_hui_les_effectifs_non_renseignes(): void
    {
        Company::factory()->create(['siren' => '100000001', 'effectifs' => 0]);
        Company::factory()->create(['siren' => '100000002', 'effectifs' => 5]);

        foreach (['100000001' => 0, '100000002' => 5] as $siren => $effectifs) {
            DB::table('vendeur_potentiels')->insert(['siren' => $siren, 'effectifs' => $effectifs]);
        }

        $entreprises = app(CompanyRepository::class)
            ->getPaginatedCompanies(['effectifs_max' => 10])
            ->pluck('siren')->sort()->values()->all();
        $vendeurs = app(VendeurRepository::class)
            ->getVendeursPotentiels(['effectifs_max' => 10])
            ->pluck('siren')->all();

        // Défaut corrigé par D4 (#195) : la liste des entreprises garde l'effectif non renseigné (0),
        // que la liste des vendeurs écarte déjà ; seule la première assertion changera.
        $this->assertSame(['100000001', '100000002'], $entreprises);
        $this->assertSame(['100000002'], $vendeurs);
    }
}
