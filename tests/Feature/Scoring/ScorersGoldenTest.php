<?php

namespace Tests\Feature\Scoring;

use App\Models\Company;
use App\Services\Scoring\Criteria\DifficultyCriterion;
use App\Services\Scoring\Criteria\TimelineCriterion;
use App\Services\Scoring\Criteria\Vendeur\DissolutionAmiableCriterion;
use App\Services\Scoring\Criteria\Vendeur\ListingDetectedCriterion;
use App\Services\Scoring\Criteria\Vendeur\RetardDepotCriterion;
use App\Services\Scoring\OpportunityScorer;
use App\Services\Scoring\VendeurScorer;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\BodaccPayload;
use Tests\Support\DateRelative;
use Tests\TestCase;

/**
 * Golden des critères qui REQUÊTENT LA BASE, et des deux scorers de bout en bout.
 *
 * Cinq critères sur treize interrogent MySQL dans `evaluate()` — la technique sans base de
 * `ScoringGoldenTest` ne s'y applique pas : ils appellent le query builder de la relation
 * (`$company->difficultyReasons()->count()`), jamais la relation chargée.
 *
 * Régénérer après un changement VOULU (et relire le diff avant de commiter) :
 *     SCORERS_GOLDEN_UPDATE=1 php artisan test --filter=ScorersGoldenTest
 */
class ScorersGoldenTest extends TestCase
{
    use RefreshDatabase;

    private const SNAPSHOT = __DIR__ . '/snapshots/scorers_golden.json';

    /** Fige `now()` pour les critères qui passent par Carbon (timeline, fenêtre de dissolution). */
    private const NOW = '2026-08-18 12:00:00';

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

    public function test_les_criteres_et_scorers_sont_inchanges(): void
    {
        $actual = $this->buildSnapshot();

        if (getenv('SCORERS_GOLDEN_UPDATE')) {
            $this->writeSnapshot($actual);
            $this->markTestSkipped('Snapshot régénéré (' . count($actual) . ' cas) — relire le diff git.');
        }

        $this->assertFileExists(
            self::SNAPSHOT,
            'Snapshot absent. Générer avec : SCORERS_GOLDEN_UPDATE=1 php artisan test --filter=ScorersGoldenTest'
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
            "%d cas sur %d ont changé :\n%s",
            count($diffs),
            count($expected),
            implode("\n", array_slice($diffs, 0, 10)) . (count($diffs) > 10 ? "\n  … (" . (count($diffs) - 10) . ' autres)' : '')
        ));
    }

    /**
     * `RetardDepotCriterion` est le seul critère dont la sortie bouge d'un mois sur l'autre : le
     * retard vaut `12 × (année courante − dernier exercice) + mois courant − 24`. Un golden y
     * dériverait — il est donc vérifié palier par palier.
     *
     * ⚠️ Conséquence de cette formule, mesurée et non corrigée : le dernier exercice étant ANNUEL,
     * les retards atteignables un mois donné sont congrus au mois modulo 12. **Un seul des deux
     * paliers intermédiaires (12-17 et 18-23) est donc atteignable à une date donnée**, et un seuil
     * ne peut être encadré exactement qu'au mois où la congruence l'autorise (24 → décembre). Ce
     * test vérifie les paliers atteignables et NOMME les autres : il ne verra pas un seuil déplacé
     * à l'intérieur d'un intervalle inatteignable ce mois-ci. Le dire vaut mieux que le masquer.
     */
    public function test_le_retard_de_depot_suit_ses_paliers(): void
    {
        $critere = new RetardDepotCriterion();
        $mois    = (int) date('m');

        $this->assertSame(0, $critere->evaluate([])['score'], 'Sans company_id : aucun point.');

        $sansExercice = $this->company(['siren' => '900000001', 'name' => 'SANS EXERCICE']);
        $this->assertSame(0, $critere->evaluate(['company_id' => $sansExercice])['score'], 'Sans exercice déposé : aucun point.');

        // Retard visé → nombre d'années à remonter, quand la congruence le permet.
        $attendus  = [0 => 0, 12 => 5, 18 => 10, 24 => 15];
        $exerces   = [];
        $inatteignables = [];

        foreach ($attendus as $retardMin => $scoreAttendu) {
            $recul = $this->reculPourRetard($retardMin, $mois);

            if ($recul === null) {
                $inatteignables[] = $retardMin;
                continue;
            }

            $siren     = $this->siren(900010000 + $retardMin);
            $companyId = $this->company(['siren' => $siren, 'name' => "RETARD {$retardMin}"]);
            DB::table('financial_data')->insert(['company_id' => $companyId, 'fiscal_year' => (int) date('Y') - $recul]);

            $resultat  = $critere->evaluate(['company_id' => $companyId]);
            $exerces[] = $retardMin;

            $this->assertSame($scoreAttendu, $resultat['score'], "Palier « retard ≥ {$retardMin} mois » : score inattendu ({$resultat['details']}).");
        }

        $this->assertContains(24, $exerces, 'Le palier maximum doit être atteignable quel que soit le mois.');
        $this->assertLessThanOrEqual(1, count($inatteignables), sprintf(
            'Au plus un palier intermédiaire est inatteignable un mois donné ; ceux-ci le sont : %s (mois %d).',
            implode(', ', $inatteignables),
            $mois
        ));
    }

    /**
     * Années à remonter pour que le retard tombe dans le palier `[$retardMin, $retardMin + 6)`,
     * ou `null` si la congruence l'interdit ce mois-ci.
     */
    private function reculPourRetard(int $retardMin, int $mois): ?int
    {
        $borneHaute = $retardMin === 24 ? 999 : $retardMin + 6;

        for ($recul = 0; $recul <= 8; $recul++) {
            $retard = max(0, ($recul * 12 + $mois - 12) - 12);

            if ($retard >= $retardMin && $retard < $borneHaute) {
                return $recul;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function buildSnapshot(): array
    {
        return $this->casDifficulty()
            + $this->casTimeline()
            + $this->casListing()
            + $this->casDissolution()
            + $this->casScorers();
    }

    /** @return array<string, mixed> */
    private function casDifficulty(): array
    {
        $critere = new DifficultyCriterion();

        $jeux = [
            'aucune'          => [],
            'une_non_grave'   => ['liquidity_crisis'],
            'une_grave'       => ['insolvency'],
            'deux_dont_grave' => ['insolvency', 'debt_burden'],
            'trois'           => ['liquidity_crisis', 'market_loss', 'competition'],
            'six'             => ['liquidity_crisis', 'market_loss', 'competition', 'debt_burden', 'structural', 'external_shock'],
        ];

        $snapshot = [];
        $n        = 0;

        foreach ($jeux as $cas => $raisons) {
            $companyId = $this->company(['siren' => $this->siren(100000000 + $n++), 'name' => "DIFF {$cas}"]);

            foreach ($raisons as $raison) {
                DB::table('difficulty_reasons')->insert(['company_id' => $companyId, 'reason' => $raison]);
            }

            $snapshot["difficulty|{$cas}"] = $critere->evaluate(Company::find($companyId));
        }

        return $snapshot;
    }

    /** @return array<string, mixed> */
    private function casTimeline(): array
    {
        $critere  = new TimelineCriterion();
        $snapshot = [];

        $sansRien = $this->company(['siren' => '200000000', 'name' => 'TL vide']);
        $snapshot['timeline|sans_rien'] = $critere->evaluate(Company::find($sansRien));

        // Repli sur `procedure_date` quand la timeline est vide.
        $procDate = $this->company(['siren' => '200000001', 'name' => 'TL procedure_date', 'procedure_date' => '2026-06-18']);
        $snapshot['timeline|procedure_date_seule'] = $critere->evaluate(Company::find($procDate));

        // Les SIX bornes du barème, encadrées à un jour près depuis la date figée — échantillonner
        // le milieu des paliers laisserait passer un seuil déplacé d'un mois.
        $dates = [
            'sous_3_mois'  => '2026-05-19',
            'pile_3_mois'  => '2026-05-18',
            'sous_6_mois'  => '2026-02-19',
            'pile_6_mois'  => '2026-02-18',
            'sous_12_mois' => '2025-08-19',
            'pile_12_mois' => '2025-08-18',
            'sous_18_mois' => '2025-02-19',
            'pile_18_mois' => '2025-02-18',
            'sous_24_mois' => '2024-08-19',
            'pile_24_mois' => '2024-08-18',
            'sous_36_mois' => '2023-08-19',
            'pile_36_mois' => '2023-08-18',
        ];

        $n = 2;
        foreach ($dates as $cas => $date) {
            $companyId = $this->company(['siren' => $this->siren(200000000 + $n++), 'name' => "TL {$cas}"]);
            DB::table('procedure_timeline')->insert(['company_id' => $companyId, 'event_type' => 'other', 'event_date' => $date]);
            $snapshot["timeline|{$cas}"] = $critere->evaluate(Company::find($companyId));
        }

        // Le dernier événement gagne, quel que soit l'ordre d'insertion.
        $multiple = $this->company(['siren' => '210000000', 'name' => 'TL multiple']);
        DB::table('procedure_timeline')->insert([
            ['company_id' => $multiple, 'event_type' => 'other', 'event_date' => '2022-08-18'],
            ['company_id' => $multiple, 'event_type' => 'other', 'event_date' => '2026-08-01'],
            ['company_id' => $multiple, 'event_type' => 'other', 'event_date' => '2024-02-18'],
        ]);
        $snapshot['timeline|plusieurs_evenements'] = $critere->evaluate(Company::find($multiple));

        return $snapshot;
    }

    /** @return array<string, mixed> */
    private function casListing(): array
    {
        $critere  = new ListingDetectedCriterion();
        $snapshot = [];

        $snapshot['listing|sans_siren']  = $critere->evaluate([]);
        $snapshot['listing|aucune']      = $critere->evaluate(['siren' => '300000000']);

        $jeux = [
            'greffe_confiance_100' => [['source' => 'greffe', 'siren_confidence' => 100, 'is_active' => 1]],
            'jal_confiance_70'     => [['source' => 'jal', 'siren_confidence' => 70, 'is_active' => 1]],
            'jal_confiance_50'     => [['source' => 'jal', 'siren_confidence' => 50, 'is_active' => 1]],
            'transentreprise'      => [['source' => 'transentreprise', 'siren_confidence' => 100, 'is_active' => 1]],
            'inactive'             => [['source' => 'greffe', 'siren_confidence' => 100, 'is_active' => 0]],
            // Greffe l'emporte sur JAL, quel que soit l'ordre d'insertion.
            'jal_puis_greffe'      => [
                ['source' => 'jal', 'siren_confidence' => 100, 'is_active' => 1],
                ['source' => 'greffe', 'siren_confidence' => 80, 'is_active' => 1],
            ],
        ];

        $n = 1;
        foreach ($jeux as $cas => $annonces) {
            $siren = $this->siren(300000000 + $n++);

            foreach ($annonces as $i => $annonce) {
                DB::table('listings')->insert($annonce + [
                    'siren'            => $siren,
                    'external_id'      => "{$siren}-{$i}",
                    'titre'            => "Fonds de commerce {$cas}",
                    'date_publication' => '2026-07-01',
                    'prix_demande'     => 150000,
                ]);
            }

            $snapshot["listing|{$cas}"] = $critere->evaluate(['siren' => $siren]);
        }

        return $snapshot;
    }

    /** @return array<string, mixed> */
    private function casDissolution(): array
    {
        $critere  = new DissolutionAmiableCriterion();
        $snapshot = [];

        $snapshot['dissolution|sans_siren'] = $critere->evaluate([]);
        $snapshot['dissolution|aucune']     = $critere->evaluate(['siren' => '400000000']);

        $jeux = [
            // ⚠️ `bodacc_raw` est une colonne JSON : MySQL la collationne en binaire, donc le
            //    `LIKE '%dissolution%'` du critère est SENSIBLE À LA CASSE. Mesuré sur la fenêtre
            //    de 36 mois : 38 082 lignes matchées sur 55 632 qui contiennent le mot — 31,5 %
            //    des dissolutions ne déclenchent jamais le bonus. Comportement actuel figé tel
            //    quel, correction = décision produit (`CLAUDE.md` §9).
            'majuscule_jamais_matchee' => ['2026-05-10', BodaccPayload::modificationsGenerales('Dissolution anticipée de la société')],
            'minuscule_json_imbrique'  => ['2026-05-10', BodaccPayload::modificationsGenerales('dissolution anticipée de la société')],
            // ⚠️ Forme OBJET, que l'API n'envoie jamais (elle envoie la chaîne JSON ci-dessus) —
            //    seule façon d'exercer l'autre branche du critère. D'où l'écriture à la main.
            'minuscule_objet_direct'   => ['2026-05-10', ['descriptif' => 'liquidation amiable décidée']],
            'hors_fenetre_36_mois'     => ['2022-01-10', BodaccPayload::modificationsGenerales('dissolution anticipée')],
        ];

        $n = 1;
        foreach ($jeux as $cas => [$date, $modifications]) {
            $siren = $this->siren(400000000 + $n++);

            DB::table('bodacc_scan')->insert([
                'siren'            => $siren,
                'type_annonce'     => 'modification',
                'date_publication' => $date,
                'bodacc_raw'       => json_encode(['fields' => ['modificationsgenerales' => $modifications]]),
            ]);

            $snapshot["dissolution|{$cas}"] = $critere->evaluate(['siren' => $siren]);
        }

        return $snapshot;
    }

    /** @return array<string, mixed> */
    private function casScorers(): array
    {
        $snapshot = [];
        $scorer   = app(OpportunityScorer::class);

        // ⚠️ `sans_donnee` ne reçoit NI raison NI timeline : c'est le seul cas qui exerce les
        //    branches « aucune donnée » des deux critères DB et le plancher de confiance. Poser
        //    des relations partout laisserait ces branches hors du golden.
        $jeux = [
            'liquidation_tpe'    => [['health_status' => 'liquidation', 'effectifs' => 3, 'naf_code' => '47.11Z', 'procedure_date' => '2026-06-18'], true],
            'redressement_sweet' => [['health_status' => 'judicial_recovery', 'effectifs' => 15, 'naf_code' => '62.01Z', 'procedure_date' => '2026-08-01'], true],
            'sans_donnee'        => [['health_status' => 'unknown', 'effectifs' => 0, 'naf_code' => null, 'procedure_date' => null], false],
        ];

        $n   = 1;
        $ids = [];

        foreach ($jeux as $cas => [$attributs, $avecRelations]) {
            $companyId = $ids[$cas] = $this->company($attributs + ['siren' => $this->siren(500000000 + $n++), 'name' => "SCORE {$cas}", 'is_target' => 1]);

            if ($avecRelations) {
                DB::table('difficulty_reasons')->insert(['company_id' => $companyId, 'reason' => 'insolvency']);
                DB::table('procedure_timeline')->insert(['company_id' => $companyId, 'event_type' => 'other', 'event_date' => '2026-05-18']);
            }

            // Relations préchargées comme le fait `scoring:calculate` — voir la remarque ci-dessous.
            $company = Company::with(['difficultyReasons', 'procedureTimeline', 'financialData'])->find($companyId);

            $snapshot["opportunity|{$cas}"] = $scorer->score($company)->toArray();
        }

        // ⚠️ MÊME entreprise que `redressement_sweet`, relations NON préchargées : la confiance
        //    tombe de `high` à `medium` alors que le SCORE est identique. `calculateConfidence()`
        //    compte les relations via `relationLoaded()` — un appelant qui ne précharge pas obtient
        //    donc une confiance plus basse pour la même entreprise.
        //    `CalculateOpportunityScoresCommand` précharge les trois ; un appel direct, non.
        $snapshot['opportunity|sans_eager_loading'] = $scorer->score(Company::find($ids['redressement_sweet']))->toArray();

        $vendeur = app(VendeurScorer::class);

        $profils = [
            'fort' => [
                'siren'                    => '600000001',
                'raison_sociale'           => 'VENDEUR FORT',
                'code_naf'                 => '56.10A',
                'date_naissance_dirigeant' => DateRelative::naissancePourAge(65),
                'date_creation_entreprise' => DateRelative::creationIlYA(25),
                'nb_signaux'               => 6,
                'types_signaux'            => 'direction,capital',
            ],
            'faible' => [
                'siren'                    => '600000002',
                'raison_sociale'           => 'VENDEUR FAIBLE',
                'code_naf'                 => '62.01Z',
                'date_naissance_dirigeant' => DateRelative::naissancePourAge(35),
                'date_creation_entreprise' => DateRelative::creationIlYA(1),
                'nb_signaux'               => 1,
                'types_signaux'            => 'autre',
            ],
            'vide' => ['siren' => '600000003'],
        ];

        foreach ($profils as $cas => $data) {
            $snapshot["vendeur|{$cas}"] = $vendeur->score($data)->toArray();
        }

        return $snapshot;
    }

    /** SIREN de test sur 9 caractères — `companies.siren` est un `varchar(255)`, tout le reste de la base un `char(9)`. */
    private function siren(int $n): string
    {
        return sprintf('%09d', $n);
    }

    /** @param array<string, mixed> $attributs */
    private function company(array $attributs): int
    {
        return DB::table('companies')->insertGetId($attributs + ['name' => 'GOLDEN SAS']);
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
