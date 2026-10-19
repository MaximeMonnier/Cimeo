<?php

namespace Tests\Feature;

use App\Models\BodaccScan;
use App\Models\Company;
use App\Models\OpportunityScore;
use App\Repository\AnalyticsRepository;
use App\Repository\CessionsRepository;
use App\Repository\CompanyRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Fige les clés de département que rendent les agrégats des cartes et des listes, avant que D5
 * (#192) ne corrige leurs expressions : `LEFT(…, 2)` ou `SUBSTRING(…, 1, 2)` regroupent
 * aujourd'hui la Guadeloupe et La Réunion sous « 97 », clé que les cartes ignorent.
 */
class DepartementRegroupementTest extends TestCase
{
    use RefreshDatabase;

    /** Paris, Corse, Guadeloupe, La Réunion. */
    private const CODES_POSTAUX = ['75001', '20000', '97100', '97400'];

    /**
     * Une famille NAF par département, pour que `top_departement` de `getSecteurs()` rende les
     * trois clés : hôtellerie à Paris, restauration traditionnelle en Corse, commerce alimentaire
     * dans les deux DOM.
     */
    private const NAF_PAR_CODE_POSTAL = [
        '75001' => '55.10Z',
        '20000' => '56.10A',
        '97100' => '47.11Z',
        '97400' => '47.11Z',
    ];

    private function creerEntreprises(): void
    {
        foreach (self::CODES_POSTAUX as $codePostal) {
            $company = Company::factory()->create(['postal_code' => $codePostal]);
            OpportunityScore::factory()->good()->create(['company_id' => $company->id]);
        }
    }

    private function creerCessions(): void
    {
        $annee = max(CessionsRepository::scanYears());

        foreach (self::NAF_PAR_CODE_POSTAL as $codePostal => $codeNaf) {
            BodaccScan::factory()->cession()->forYear($annee)->create([
                'sous_type' => 'Vente',
                'categorie_vente' => 'Fonds de commerce',
                'prix_cession' => null,
                'code_postal' => $codePostal,
                'code_naf' => $codeNaf,
            ]);
        }
    }

    /**
     * Ensemble trié des clés, en chaînes : PHP change en entier une clé de tableau numérique,
     * `75` comme `'75'`.
     *
     * @param  iterable<mixed>  $cles
     * @return string[]
     */
    private function ensemble(iterable $cles): array
    {
        return collect($cles)->map(fn ($cle) => (string) $cle)->unique()->sort()->values()->all();
    }

    // Défaut corrigé par D5 (#192).
    public function test_get_top_regions_regroupe_aujourd_hui_les_dom_sous_97(): void
    {
        $this->creerEntreprises();

        $regions = app(AnalyticsRepository::class)->getTopRegions();

        $this->assertSame(['20', '75', '97'], $this->ensemble($regions->keys()));
        $this->assertSame(2, (int) $regions['97']['count']);
    }

    // Défaut corrigé par D5 (#192).
    public function test_get_geographic_data_regroupe_aujourd_hui_les_dom_sous_97(): void
    {
        $this->creerEntreprises();

        $donnees = app(AnalyticsRepository::class)->getGeographicData();

        $this->assertSame(['20', '75', '97'], $this->ensemble($donnees->pluck('department')));
        $this->assertSame(2, (int) $donnees->firstWhere('department', '97')['count']);
    }

    // Défaut corrigé par D5 (#192).
    public function test_get_secteurs_regroupe_aujourd_hui_les_dom_sous_97(): void
    {
        $this->creerCessions();

        $secteurs = app(CessionsRepository::class)->getSecteurs(['year' => 0]);

        $this->assertSame(['20', '75', '97'], $this->ensemble($secteurs->pluck('top_departement')));
    }

    // Défaut corrigé par D5 (#192).
    public function test_get_carte_regroupe_aujourd_hui_les_dom_sous_97(): void
    {
        $this->creerCessions();

        $carte = app(CessionsRepository::class)->getCarte(['year' => 0]);

        $this->assertSame(['20', '75', '97'], $this->ensemble($carte->pluck('departement')));
        $this->assertSame(2, $carte->first(fn ($ligne) => (string) $ligne['departement'] === '97')['count']);
    }

    // Défaut corrigé par D5 (#192).
    public function test_get_distinct_departments_regroupe_aujourd_hui_les_dom_sous_97(): void
    {
        $this->creerEntreprises();

        $departements = app(CompanyRepository::class)->getDistinctDepartments();

        $this->assertSame(['20', '75', '97'], $this->ensemble($departements));
    }
}
