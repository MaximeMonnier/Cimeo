<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Repository\CompanyRepository;
use App\Repository\VendeurRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Fige le filtre « effectif maximum » des listes, avant que le lot 7 (#345, qui reprend D4) ne le corrige.
 */
class EffectifsTest extends TestCase
{
    use RefreshDatabase;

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
