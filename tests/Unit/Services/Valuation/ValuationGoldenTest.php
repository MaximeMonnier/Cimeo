<?php

namespace Tests\Unit\Services\Valuation;

use App\Models\Company;
use App\Models\FinancialData;
use App\Services\Valuation\Strategies\EmployeeMultipleMethod;
use App\Services\Valuation\Strategies\PatrimonialMethod;
use App\Services\Valuation\Strategies\RevenueMultipleMethod;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Tests\TestCase;

/**
 * Test de caractérisation des 3 méthodes de valorisation — le CONTRAT avant refonte.
 *
 * Fige ce que les stratégies répondent aujourd'hui sur chaque division NAF connue de leurs
 * tables sectorielles × chaque `health_status`, plus les codes mal formés. Une erreur de
 * mapping secteur → multiple ne lève aucune exception : elle produit des prix faux sur les
 * 23 795 valorisations en base. Seul un golden le voit.
 *
 * Régénérer après un changement VOULU (et relire le diff avant de commiter) :
 *     VALUATION_GOLDEN_UPDATE=1 php artisan test --filter=ValuationGoldenTest
 */
class ValuationGoldenTest extends TestCase
{
    private const SNAPSHOT = __DIR__ . '/snapshots/valuation_golden.json';

    /**
     * ⚠️ Deux ajustements dépendent de l'année courante (âge du bilan, confiance) — sans date
     *    figée le snapshot changerait tout seul au 1er janvier.
     */
    private const NOW = '2026-08-18 12:00:00';

    /** Statuts reconnus par `HealthCoefficients`, plus un inconnu pour la branche `default`. */
    private const HEALTH_STATUSES = [
        'liquidation',
        'judicial_recovery',
        'collective_procedure',
        'in_difficulty',
        'healthy',
        'unknown',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(self::NOW);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_les_valorisations_sont_inchangees(): void
    {
        $actual = $this->buildSnapshot();

        if (getenv('VALUATION_GOLDEN_UPDATE')) {
            $this->writeSnapshot($actual);
            $this->markTestSkipped('Snapshot régénéré (' . count($actual) . ' cas) — relire le diff git.');
        }

        $this->assertFileExists(
            self::SNAPSHOT,
            'Snapshot absent. Générer avec : VALUATION_GOLDEN_UPDATE=1 php artisan test --filter=ValuationGoldenTest'
        );

        $expected = json_decode(file_get_contents(self::SNAPSHOT), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(
            array_keys($expected),
            array_keys($actual),
            'Le corpus a changé de composition — golden et corpus doivent évoluer ensemble.'
        );

        $diffs = [];
        foreach ($expected as $cas => $ref) {
            if ($actual[$cas] !== $ref) {
                $diffs[] = sprintf(
                    "  %s\n    attendu %s\n    obtenu  %s",
                    $cas,
                    json_encode($ref, JSON_UNESCAPED_UNICODE),
                    json_encode($actual[$cas], JSON_UNESCAPED_UNICODE)
                );
            }
        }

        $this->assertSame([], $diffs, sprintf(
            "%d cas sur %d ont changé de valorisation :\n%s",
            count($diffs),
            count($expected),
            implode("\n", array_slice($diffs, 0, 10)) . (count($diffs) > 10 ? "\n  … (" . (count($diffs) - 10) . ' autres)' : '')
        ));
    }

    /**
     * Le corpus doit contenir CHAQUE division listée dans les 3 tables sectorielles — sinon il
     * ne protège pas ce qu'on croit : une entrée non testée peut disparaître en silence.
     */
    public function test_le_corpus_couvre_toutes_les_divisions_tarifees(): void
    {
        $divisionsTestees = array_map(
            fn ($code) => substr(str_replace('.', '', trim((string) $code)), 0, 2),
            $this->codesNaf()
        );

        $nonCouvertes = array_values(array_diff($this->divisionsTarifees(), $divisionsTestees));

        $this->assertSame([], $nonCouvertes, 'Divisions tarifées mais jamais testées : ' . implode(', ', $nonCouvertes));
    }

    /**
     * Toutes les divisions citées par au moins une des 3 tables sectorielles.
     *
     * @return list<string>
     */
    private function divisionsTarifees(): array
    {
        $tables = [
            $this->constanteProtegee(EmployeeMultipleMethod::class, 'SECTOR_MULTIPLES'),
            $this->constanteProtegee(RevenueMultipleMethod::class, 'SECTOR_MULTIPLES'),
            $this->constanteProtegee(PatrimonialMethod::class, 'SECTOR_ASSET_QUALITY'),
        ];

        $divisions = [];
        foreach ($tables as $table) {
            foreach (array_keys($table) as $cle) {
                if ($cle !== 'default') {
                    $divisions[] = (string) $cle;
                }
            }
        }

        $divisions = array_values(array_unique($divisions));
        sort($divisions);

        return $divisions;
    }

    /** @return array<string, mixed> */
    private function constanteProtegee(string $classe, string $nom): array
    {
        $valeur = (new \ReflectionClass($classe))->getConstant($nom);

        $this->assertIsArray($valeur, "{$classe}::{$nom} a disparu — si la table sectorielle a déménagé, ce test doit la suivre à sa nouvelle source.");

        return $valeur;
    }

    /**
     * Un code complet par division tarifée, plus les divisions absentes des tables (branche
     * `default`) et les formes de code que la production rencontre réellement.
     *
     * @return list<?string>
     */
    private function codesNaf(): array
    {
        $codes = array_map(fn ($d) => $d . '.01Z', $this->divisionsTarifees());

        return array_merge($codes, [
            // Divisions absentes des tables → multiple par défaut
            '01.11Z',
            '85.31Z',
            '99.00Z',
            // Formes de code réellement rencontrées en base
            null,            // naf_code non renseigné
            '',              // chaîne vide
            '6201Z',         // ancienne forme non pointée
            '62',            // division seule
            '0000Z',         // marqueur « inconnu » (§8.5)
            ' 62.01Z',       // espace parasite en tête
            '62.01Z ',       // espace parasite en fin
            'XX.YYZ',        // valeur non numérique
        ]);
    }

    /** @return array<string, array<string, mixed>> */
    private function buildSnapshot(): array
    {
        $strategies = [
            'effectifs'    => new EmployeeMultipleMethod(),
            'ca'           => new RevenueMultipleMethod(),
            'patrimoniale' => new PatrimonialMethod(),
        ];

        $snapshot = [];

        foreach ($this->codesNaf() as $naf) {
            foreach (self::HEALTH_STATUSES as $health) {
                $cas     = sprintf('%s|%s', $naf ?? '<null>', $health);
                $company = $this->buildCompany($naf, $health);

                $resultats = [];
                foreach ($strategies as $nom => $strategy) {
                    $resultats[$nom] = $strategy->isApplicable($company)
                        ? $strategy->calculate($company)->toArray()
                        : null;
                }

                $snapshot[$cas] = $resultats;
            }
        }

        // ⚠️ Aller-retour JSON obligatoire : `fiscal_year_end` est casté en Carbon, qui ne
        //    revient pas objet du fichier. Sans ça, les 204 cas « diffèrent » toujours.
        return json_decode(
            json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    /**
     * Entreprise synthétique — les deux relations lues par les stratégies sont PRÉCHARGÉES.
     *
     * ⚠️ C'est ce qui garde ce test hors base : chaque accès des stratégies est gardé par
     *    `relationLoaded()`, donc une relation posée à la main n'émet aucune requête.
     *    Ne jamais retirer ces `setRelation` (cf. `tests/CLAUDE.md` §3).
     */
    private function buildCompany(?string $naf, string $health): Company
    {
        $company = (new Company())->forceFill([
            'id'            => 1,
            'name'          => 'GOLDEN SAS',
            'siren'         => '000000001',
            'naf_code'      => $naf,
            'health_status' => $health,
            'effectifs'     => 12,
        ]);

        $company->setRelation('financialData', new Collection([
            $this->buildFinancialData('2024-12-31', 1_000_000, 50_000),
            $this->buildFinancialData('2023-12-31', 900_000, 30_000),
        ]));
        $company->setRelation('difficultyReasons', new Collection());

        return $company;
    }

    private function buildFinancialData(string $fiscalYearEnd, int $revenue, int $profit): FinancialData
    {
        return (new FinancialData())->forceFill([
            'fiscal_year'       => (int) substr($fiscalYearEnd, 0, 4),
            'fiscal_year_end'   => $fiscalYearEnd,
            'revenue'           => $revenue,
            'profit'            => $profit,
            'total_assets'      => 800_000,
            'total_liabilities' => 300_000,
            'equity'            => 500_000,
            'debt_ratio'        => 0.375,
            'source'            => 'golden',
        ]);
    }

    /** @param array<string, mixed> $snapshot */
    private function writeSnapshot(array $snapshot): void
    {
        if (! is_dir(dirname(self::SNAPSHOT))) {
            mkdir(dirname(self::SNAPSHOT), 0755, true);
        }

        file_put_contents(
            self::SNAPSHOT,
            json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n"
        );
    }
}
