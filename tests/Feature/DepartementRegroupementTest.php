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
 * Clés de département que rendent les agrégats des cartes et des listes. Les entreprises lisent
 * le département stocké (ADR-013) ; les cessions, avant que D5 (#192) ne corrige leurs
 * expressions, regroupent encore la Guadeloupe et La Réunion sous « 97 » par `LEFT(…, 2)`, clé
 * que les cartes ignorent.
 */
class DepartementRegroupementTest extends TestCase
{
    use RefreshDatabase;

    /** Paris, Corse, Guadeloupe, La Réunion : code postal → département stocké. */
    private const DEPARTEMENT_PAR_CODE_POSTAL = [
        '75001' => '75',
        '20000' => '20',
        '97100' => '971',
        '97400' => '974',
    ];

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
        foreach (self::DEPARTEMENT_PAR_CODE_POSTAL as $codePostal => $departement) {
            $company = Company::factory()->create(['postal_code' => $codePostal, 'departement' => $departement]);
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

    public function test_get_top_regions_separe_les_dom_par_departement_stocke(): void
    {
        $this->creerEntreprises();

        $regions = app(AnalyticsRepository::class)->getTopRegions();

        $this->assertSame(['20', '75', '971', '974'], $this->ensemble($regions->keys()));
        $this->assertSame(1, (int) $regions['971']['count']);
    }

    public function test_get_geographic_data_separe_les_dom_par_departement_stocke(): void
    {
        $this->creerEntreprises();

        $donnees = app(AnalyticsRepository::class)->getGeographicData();

        $this->assertSame(['20', '75', '971', '974'], $this->ensemble($donnees->pluck('department')));
        $this->assertSame(1, (int) $donnees->firstWhere('department', '974')['count']);
        $this->assertSame(1, (int) $donnees->firstWhere('department', '974')['good']);
    }

    public function test_get_top_regions_ignore_une_entreprise_sans_departement_stocke(): void
    {
        $company = Company::factory()->create(['postal_code' => '13001', 'departement' => null]);
        OpportunityScore::factory()->good()->create(['company_id' => $company->id]);

        $this->assertSame([], $this->ensemble(app(AnalyticsRepository::class)->getTopRegions()->keys()));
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

    public function test_get_distinct_departments_rend_les_departements_stockes(): void
    {
        $this->creerEntreprises();
        Company::factory()->create(['postal_code' => '13001', 'departement' => null]);

        $departements = app(CompanyRepository::class)->getDistinctDepartments();

        $this->assertSame(['20', '75', '971', '974'], $this->ensemble($departements));
    }
}
