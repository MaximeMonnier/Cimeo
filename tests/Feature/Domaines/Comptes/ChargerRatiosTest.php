<?php

use App\Domaines\Commun\AppelsExternes\Economie\LireJeu;
use App\Domaines\Commun\AppelsExternes\Economie\TelechargerJeu;
use App\Models\Company;
use App\Models\CompanyValuation;
use App\Models\FinancialData;
use App\Models\SireneEntreprise;
use App\Models\TacheAvancement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

/**
 * Chargement du compte de résultat du jeu des ratios BCE / INPI (ADR-015).
 */
uses(RefreshDatabase::class);

const TACHE_RATIOS = 'comptes:charger-ratios';
const SIREN_RATIOS = '552100554';
const SIREN_RATIOS_AUTRE = '732829320';
const JEU_MODIFIE = '2026-09-15T09:28:24.585000+00:00';
const ENTETE_RATIOS = "siren;date_cloture_exercice;chiffre_d_affaires;ebe;resultat_net;confidentiality;type_bilan\n";

beforeEach(function (): void {
    Date::setTestNow('2026-11-29 10:00:00');
    Sleep::fake(syncWithCarbon: true);
    Storage::fake('entreprises');
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/**
 * @param  string|null  $csv  null : l'extrait de trois lignes de `tests/Support`
 */
function jeuDesRatios(?string $csv = null, string $modifie = JEU_MODIFIE): MockClient
{
    // Un second `global()` garde les réponses du premier : un jeu mis à jour se simule sur un client neuf.
    MockClient::destroyGlobal();

    return MockClient::global([
        LireJeu::class => MockResponse::make(['dataset_id' => 'ratios_inpi_bce', 'metas' => ['default' => ['modified' => $modifie]]]),
        TelechargerJeu::class => MockResponse::make(
            $csv ?? (string) file_get_contents(base_path('tests/Support/ratios-inpi-bce-extrait.csv')),
            200,
            ['Content-Type' => 'text/csv; charset=utf-8'],
        ),
    ]);
}

function chargerLesRatios(): int
{
    return Artisan::call(TACHE_RATIOS);
}

test('le compte de résultat d\'une entreprise suivie est écrit avec sa source et sa date', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_RATIOS]);
    jeuDesRatios();

    expect(chargerLesRatios())->toBe(0);

    $ligne = FinancialData::query()->sole();

    expect($ligne->siren)->toBe(SIREN_RATIOS)
        ->and($ligne->company_id)->toBe($entreprise->id)
        ->and($ligne->fiscal_year)->toBe(2023)
        ->and($ligne->fiscal_year_end->toDateString())->toBe('2023-12-31')
        ->and([$ligne->revenue, $ligne->ebitda, $ligne->profit])->toBe([1_200_000, 150_000, 80_000])
        ->and($ligne->compte_resultat_source)->toBe('ratios_bce_inpi')
        ->and($ligne->compte_resultat_maj_le->toDateString())->toBe('2026-09-15')
        ->and($ligne->source)->toBe('ratios_bce_inpi')
        ->and(Artisan::all()[TACHE_RATIOS]->bilan()->traites)->toBe(1);
});

test('un SIREN hors du périmètre suivi est ignoré, un employeur du stock est écrit sans entreprise', function (): void {
    SireneEntreprise::query()->forceCreate(['siren' => SIREN_RATIOS, 'est_employeur' => false]);
    SireneEntreprise::query()->forceCreate(['siren' => SIREN_RATIOS_AUTRE, 'est_employeur' => true]);
    jeuDesRatios();

    chargerLesRatios();

    $ligne = FinancialData::query()->sole();

    expect($ligne->siren)->toBe(SIREN_RATIOS_AUTRE)
        ->and($ligne->company_id)->toBeNull()
        ->and($ligne->revenue)->toBeNull()
        ->and($ligne->ebitda)->toBeNull()
        ->and($ligne->profit)->toBe(45_000);
});

test('un exercice par année : la clôture la plus tardive, les comptes consolidés écartés', function (): void {
    Company::factory()->create(['siren' => SIREN_RATIOS]);
    jeuDesRatios(ENTETE_RATIOS
        .SIREN_RATIOS.";2022-03-31;100;10;1;Public;C\n"
        .SIREN_RATIOS.";2022-12-31;200;20;2;Public;C\n"
        .SIREN_RATIOS.";2023-12-31;300;30;3;Public;C\n"
        .SIREN_RATIOS.";2023-12-31;900000;90000;9000;Public;K\n");

    chargerLesRatios();

    $lignes = FinancialData::query()->orderBy('fiscal_year_end')->get();

    expect($lignes->pluck('fiscal_year_end')->map->toDateString()->all())->toBe(['2022-12-31', '2023-12-31'])
        ->and($lignes->pluck('revenue')->all())->toBe([200, 300]);
});

test('une ligne de DataInfogreffe de même clôture est reprise, ses autres colonnes gardées', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_RATIOS]);
    FinancialData::factory()->for($entreprise)->create([
        'fiscal_year' => 2023,
        'fiscal_year_end' => '2023-12-31',
        'revenue' => 5,
        'total_assets' => 777,
        'source' => 'datainfogreffe',
    ]);
    jeuDesRatios();

    chargerLesRatios();

    $ligne = FinancialData::query()->sole();

    expect($ligne->source)->toBe('ratios_bce_inpi')
        ->and($ligne->revenue)->toBe(1_200_000)
        ->and($ligne->total_assets)->toBe(777);
});

test('une ligne de DataInfogreffe d\'une clôture plus ancienne est reprise sans garder ses montants', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_RATIOS]);
    FinancialData::factory()->for($entreprise)->create([
        'fiscal_year' => 2023,
        'fiscal_year_end' => '2023-09-30',
        'revenue' => 5,
        'total_assets' => 777,
        'equity' => 77,
        'source' => 'datainfogreffe',
    ]);
    jeuDesRatios();

    chargerLesRatios();

    expect(FinancialData::query()->sole())
        ->source->toBe('ratios_bce_inpi')
        ->fiscal_year_end->toDateString()->toBe('2023-12-31')
        ->revenue->toBe(1_200_000)
        ->total_assets->toBeNull()
        ->equity->toBeNull();
});

test('deux exercices de la même année écrits par l\'ancien code : la clôture la plus tardive tient l\'année, l\'autre ligne s\'efface', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_RATIOS]);
    $tardive = FinancialData::factory()->for($entreprise)->create(['fiscal_year' => 2023, 'fiscal_year_end' => '2023-12-31', 'revenue' => 1]);
    FinancialData::factory()->for($entreprise)->create(['fiscal_year' => 2023, 'fiscal_year_end' => '2023-06-30', 'revenue' => 2]);
    jeuDesRatios(ENTETE_RATIOS.SIREN_RATIOS.";2023-06-30;300;30;3;Public;C\n");

    expect(chargerLesRatios())->toBe(0)
        ->and(FinancialData::query()->sole())->id->toBe($tardive->id)->revenue->toBe(1)
        ->and(Artisan::all()[TACHE_RATIOS]->bilan()->traites)->toBe(0);
});

test('deux clôtures d\'une année lues dans deux lots, sur deux lignes de l\'ancien code : une seule ligne reste, la plus tardive', function (string $premiere, string $seconde): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_RATIOS]);
    FinancialData::factory()->for($entreprise)->create(['fiscal_year' => 2019, 'fiscal_year_end' => '2019-06-30', 'revenue' => 1]);
    FinancialData::factory()->for($entreprise)->create(['fiscal_year' => 2019, 'fiscal_year_end' => '2019-12-31', 'revenue' => 2]);
    $montants = ['2019-06-30' => '100;10;1', '2019-12-31' => '200;20;2'];
    // 999 lignes d'un SIREN hors du périmètre suivi : la seconde clôture tombe dans le lot suivant.
    $remplissage = str_repeat(SIREN_RATIOS_AUTRE.";2019-12-31;1;1;1;Public;C\n", 999);
    jeuDesRatios(ENTETE_RATIOS
        .SIREN_RATIOS.";{$premiere};{$montants[$premiere]};Public;C\n"
        .$remplissage
        .SIREN_RATIOS.";{$seconde};{$montants[$seconde]};Public;C\n");

    expect(chargerLesRatios())->toBe(0);

    $ligne = FinancialData::query()->sole();

    expect($ligne->fiscal_year_end->toDateString())->toBe('2019-12-31')
        ->and($ligne->revenue)->toBe(200)
        ->and($ligne->compte_resultat_source)->toBe('ratios_bce_inpi');
})->with([
    'plus ancienne d\'abord' => ['2019-06-30', '2019-12-31'],
    'plus tardive d\'abord' => ['2019-12-31', '2019-06-30'],
]);

test('une ligne écrite avant l\'entreprise la reçoit, même si l\'entreprise porte cette clôture sous un autre SIREN', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_RATIOS]);
    $autreSiren = FinancialData::factory()->for($entreprise)->create(['siren' => '999999999', 'fiscal_year' => 2023, 'fiscal_year_end' => '2023-12-31', 'revenue' => 5]);
    $sansEntreprise = FinancialData::factory()->create(['company_id' => null, 'siren' => SIREN_RATIOS, 'fiscal_year' => 2023, 'fiscal_year_end' => '2023-12-31', 'revenue' => 6]);
    jeuDesRatios();

    expect(chargerLesRatios())->toBe(0)
        ->and($sansEntreprise->refresh())->revenue->toBe(1_200_000)->company_id->toBe($entreprise->id)
        ->and($autreSiren->refresh())->revenue->toBe(5)->company_id->toBe($entreprise->id);
});

test('une ligne sans clôture ne prend jamais l\'exercice d\'une ligne datée de la même année : elle s\'efface', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_RATIOS]);
    FinancialData::factory()->for($entreprise)->create(['fiscal_year' => 2023, 'fiscal_year_end' => null, 'revenue' => 7]);
    $datee = FinancialData::factory()->for($entreprise)->create(['fiscal_year' => 2023, 'fiscal_year_end' => '2023-09-30', 'revenue' => 8]);
    jeuDesRatios();

    chargerLesRatios();

    expect(FinancialData::query()->sole())->id->toBe($datee->id)->revenue->toBe(1_200_000)
        ->and($datee->refresh()->fiscal_year_end->toDateString())->toBe('2023-12-31');
});

test('un chiffre vide du jeu n\'efface pas celui qu\'un PDF a complété', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_RATIOS_AUTRE]);
    FinancialData::factory()->for($entreprise)->create([
        'fiscal_year' => 2023,
        'fiscal_year_end' => '2023-06-30',
        'revenue' => 4242,
        'revenue_source' => 'pdf',
        'revenue_maj_le' => '2026-11-01 00:00:00',
    ]);
    jeuDesRatios();

    chargerLesRatios();

    expect(FinancialData::query()->sole())
        ->revenue->toBe(4242)
        ->revenue_source->toBe('pdf')
        ->profit->toBe(45_000);
});

test('un jeu déjà chargé n\'est ni téléchargé ni relu', function (): void {
    Company::factory()->create(['siren' => SIREN_RATIOS]);
    $client = jeuDesRatios();

    chargerLesRatios();
    FinancialData::query()->delete();
    chargerLesRatios();

    $client->assertSentCount(3);
    expect(FinancialData::query()->count())->toBe(0)
        ->and(TacheAvancement::query()->where('tache', TACHE_RATIOS)->value('position'))->toBe(JEU_MODIFIE);
});

test('un jeu mis à jour est relu, sans doublon', function (): void {
    Company::factory()->create(['siren' => SIREN_RATIOS]);
    jeuDesRatios();
    chargerLesRatios();

    jeuDesRatios(modifie: '2026-10-15T09:00:00.000000+00:00');
    chargerLesRatios();

    expect(FinancialData::query()->count())->toBe(1)
        ->and(FinancialData::query()->sole()->compte_resultat_maj_le->toDateString())->toBe('2026-10-15');
});

test('un exercice plus ancien que celui déjà écrit ne le fait pas reculer', function (): void {
    Company::factory()->create(['siren' => SIREN_RATIOS]);
    jeuDesRatios(ENTETE_RATIOS.SIREN_RATIOS.";2023-12-31;300;30;3;Public;C\n");
    chargerLesRatios();

    jeuDesRatios(ENTETE_RATIOS.SIREN_RATIOS.";2023-06-30;100;10;1;Public;C\n", '2026-10-15T09:00:00.000000+00:00');
    chargerLesRatios();

    expect(FinancialData::query()->sole())
        ->fiscal_year_end->toDateString()->toBe('2023-12-31')
        ->revenue->toBe(300);
});

test('une clôture plus tardive écrite par une autre source tient l\'année : l\'exercice plus ancien du jeu n\'écrit rien', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_RATIOS]);
    $longue = FinancialData::factory()->for($entreprise)->create([
        'fiscal_year' => 2023,
        'fiscal_year_end' => '2023-12-31',
        'revenue' => 5,
        'total_assets' => 777,
        'source' => 'datainfogreffe',
    ]);
    jeuDesRatios(ENTETE_RATIOS.SIREN_RATIOS.";2023-06-30;300;30;3;Public;C\n");

    chargerLesRatios();

    expect($longue->refresh())
        ->fiscal_year_end->toDateString()->toBe('2023-12-31')
        ->revenue->toBe(5)
        ->source->toBe('datainfogreffe')
        ->and(FinancialData::query()->count())->toBe(1);
});

test('un exercice plus tardif reprend la ligne qu\'un PDF a créée, sans garder les montants du PDF', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_RATIOS]);
    $courte = FinancialData::factory()->for($entreprise)->create([
        'fiscal_year' => 2023,
        'fiscal_year_end' => '2023-06-30',
        'revenue' => 4242,
        'revenue_source' => 'pdf',
        'revenue_maj_le' => '2026-11-01 00:00:00',
        'total_assets' => 888,
        'total_assets_source' => 'pdf',
        'total_assets_maj_le' => '2026-11-01 00:00:00',
        'source' => 'pdf',
    ]);
    jeuDesRatios(ENTETE_RATIOS.SIREN_RATIOS.";2023-12-31;300;30;3;Public;C\n");

    chargerLesRatios();

    expect($courte->refresh())
        ->fiscal_year_end->toDateString()->toBe('2023-12-31')
        ->revenue->toBe(300)
        ->revenue_source->toBeNull()
        ->total_assets->toBeNull()
        ->total_assets_source->toBeNull()
        ->and(FinancialData::query()->count())->toBe(1);
});

test('une ligne illisible ou un SIREN mal formé se compte à part sans faire échouer la tâche', function (): void {
    Company::factory()->create(['siren' => '123456789']);
    Company::factory()->create(['siren' => SIREN_RATIOS]);
    jeuDesRatios(ENTETE_RATIOS
        .SIREN_RATIOS.";2023-12-31;300;30;3;Public;C\n"
        .SIREN_RATIOS.";pas-une-date;300;30;3;Public;C\n"
        ."123456789;2023-12-31;300;30;3;Public;C\n");

    expect(chargerLesRatios())->toBe(0)
        ->and(Artisan::output())->toContain('lignes illisibles : 1, SIREN mal formés : 1')
        ->and(FinancialData::query()->sole()->siren)->toBe(SIREN_RATIOS);
});

test('le fichier est supprimé après le chargement, et aussi après un fichier mal formé, qui laisse le jeu à recharger', function (): void {
    Company::factory()->create(['siren' => SIREN_RATIOS]);
    jeuDesRatios();
    chargerLesRatios();

    expect(Storage::disk('entreprises')->exists('ratios/ratios_inpi_bce.csv'))->toBeFalse();

    TacheAvancement::query()->delete();
    jeuDesRatios("siren;ebe\n".SIREN_RATIOS.";1\n");

    expect(chargerLesRatios())->toBe(1)
        ->and(Storage::disk('entreprises')->exists('ratios/ratios_inpi_bce.csv'))->toBeFalse()
        ->and(TacheAvancement::query()->where('tache', TACHE_RATIOS)->value('position'))->toBeNull();
});

test('une fiche du jeu sans date de mise à jour lisible est un échec, sans téléchargement', function (): void {
    $client = MockClient::global([
        LireJeu::class => MockResponse::make(['metas' => ['default' => ['modified' => null]]]),
    ]);

    expect(chargerLesRatios())->toBe(1);
    $client->assertNotSent(TelechargerJeu::class);
});

test('une cible dont le compte de résultat est chargé se valorise sans erreur', function (): void {
    $cible = Company::factory()->create(['siren' => SIREN_RATIOS, 'is_target' => true]);
    jeuDesRatios();
    chargerLesRatios();

    expect(Artisan::call('scores:valoriser'))->toBe(0)
        ->and(CompanyValuation::query()->where('siren', $cible->siren)->value('valuation_median'))->toBeGreaterThan(0);
});
