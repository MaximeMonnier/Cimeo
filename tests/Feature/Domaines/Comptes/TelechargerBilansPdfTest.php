<?php

use App\Domaines\Commun\AppelsExternes\Rne\ListerDocuments;
use App\Domaines\Commun\AppelsExternes\Rne\SeConnecter;
use App\Domaines\Commun\AppelsExternes\Rne\TelechargerBilan;
use App\Models\Company;
use App\Models\ComptePdf;
use App\Models\FinancialData;
use App\Models\RneEntreprise;
use App\Models\TacheAvancement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;

/**
 * `comptes:telecharger-bilans-pdf` : le dernier bilan clos dans les 36 mois de chaque cible,
 * gardé sur le disque `entreprises` et suivi dans `comptes_pdf` (ADR-014, ADR-015).
 */
uses(RefreshDatabase::class);

const TACHE_TELECHARGER = 'comptes:telecharger-bilans-pdf';
const SIREN_PDF_UN = '100000009';
const SIREN_PDF_DEUX = '100000017';
const SIREN_PDF_TROIS = '100000025';

beforeEach(function (): void {
    Date::setTestNow('2026-11-29 10:00:00');
    Sleep::fake(syncWithCarbon: true);
    Storage::fake('entreprises');
    config(['services.inpi.username' => 'identifiant-de-test', 'services.inpi.password' => 'mot-de-passe-de-test']);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/**
 * @return array<string, mixed>
 */
function unBilan(string $id, string $cloture, bool $supprime = false): array
{
    return ['id' => $id, 'dateCloture' => $cloture, 'dateDepot' => '2026-03-01', 'deleted' => $supprime, 'confidentiality' => 'Public'];
}

function unePdf(string $contenu = '%PDF-1.4 essai'): MockResponse
{
    return MockResponse::make($contenu, 200, ['Content-Type' => 'application/pdf']);
}

/**
 * Le RNE simulé : la liste des documents par SIREN (un SIREN sans réponse est introuvable), le PDF
 * par identifiant de bilan (un identifiant sans réponse est un 404).
 *
 * @param  array<string, MockResponse|array<string, mixed>>  $documents
 * @param  array<string, MockResponse>  $pdf
 */
function rneAvecBilans(array $documents, array $pdf = []): void
{
    MockClient::destroyGlobal();
    MockClient::global([
        SeConnecter::class => MockResponse::make(['token' => 'jeton-de-test']),
        ListerDocuments::class => function (PendingRequest $envoi) use ($documents): MockResponse {
            $reponse = $documents[basename(dirname($envoi->getRequest()->resolveEndpoint()))] ?? MockResponse::make([], 404);

            return $reponse instanceof MockResponse ? $reponse : MockResponse::make($reponse);
        },
        TelechargerBilan::class => fn (PendingRequest $envoi): MockResponse => $pdf[basename(dirname($envoi->getRequest()->resolveEndpoint()))] ?? MockResponse::make([], 404),
    ]);
}

function appelsRne(string $requete): int
{
    return count(array_filter(
        MockClient::getGlobal()->getRecordedResponses(),
        fn ($reponse): bool => $reponse->getRequest() instanceof $requete,
    ));
}

function uneCible(string $siren, bool $cible = true): Company
{
    return Company::factory()->create(['siren' => $siren, 'is_target' => $cible]);
}

function telechargerLesBilans(?string $limite = null): int
{
    return Artisan::call(TACHE_TELECHARGER, $limite === null ? [] : ['--limite' => $limite]);
}

test('le dernier bilan clos dans les 36 mois est gardé sur le disque et suivi à lire', function (): void {
    $entreprise = uneCible(SIREN_PDF_UN);
    rneAvecBilans(
        [SIREN_PDF_UN => ['bilans' => [unBilan('ancien', '2024-12-31'), unBilan('recent', '2025-12-31'), unBilan('hors', '2023-06-30')]]],
        ['recent' => unePdf('%PDF-recent')],
    );

    expect(telechargerLesBilans())->toBe(0);

    $pdf = ComptePdf::query()->sole();

    expect($pdf->siren)->toBe(SIREN_PDF_UN)
        ->and($pdf->company_id)->toBe($entreprise->id)
        ->and($pdf->bilan_id)->toBe('recent')
        ->and($pdf->date_cloture->toDateString())->toBe('2025-12-31')
        ->and($pdf->etat)->toBe('a_lire')
        ->and(Storage::disk('entreprises')->get('bilans/'.SIREN_PDF_UN.'/recent.pdf'))->toBe('%PDF-recent')
        ->and(Storage::disk('entreprises')->allFiles())->toBe(['bilans/'.SIREN_PDF_UN.'/recent.pdf'])
        ->and(appelsRne(TelechargerBilan::class))->toBe(1);
});

test('un bilan clos depuis plus de 36 mois, ou seulement marqué deleted, ne se télécharge pas', function (): void {
    uneCible(SIREN_PDF_UN);
    uneCible(SIREN_PDF_DEUX);
    rneAvecBilans([
        SIREN_PDF_UN => ['bilans' => [unBilan('hors', '2023-11-28')]],
        SIREN_PDF_DEUX => ['bilans' => [unBilan('efface', '2025-12-31', true)]],
    ]);

    expect(telechargerLesBilans())->toBe(0)
        ->and(ComptePdf::query()->count())->toBe(0)
        ->and(appelsRne(TelechargerBilan::class))->toBe(0);
});

test('un bilan clos tout juste dans les 36 mois est lu', function (): void {
    uneCible(SIREN_PDF_UN);
    rneAvecBilans([SIREN_PDF_UN => ['bilans' => [unBilan('limite', '2023-11-29')]]], ['limite' => unePdf()]);

    telechargerLesBilans();

    expect(ComptePdf::query()->sole()->bilan_id)->toBe('limite');
});

test('une entreprise sans bilan, dont l\'INPI omet la liste, n\'est pas un échec', function (): void {
    uneCible(SIREN_PDF_UN);
    rneAvecBilans([SIREN_PDF_UN => ['actes' => []]]);

    expect(telechargerLesBilans())->toBe(0)
        ->and(appelsRne(ListerDocuments::class))->toBe(1)
        ->and(ComptePdf::query()->count())->toBe(0);
});

test('une entreprise sans aucun document, dont l\'INPI rend une liste vide, n\'est pas un échec', function (): void {
    uneCible(SIREN_PDF_UN);
    rneAvecBilans([SIREN_PDF_UN => MockResponse::make('[]')]);

    expect(telechargerLesBilans())->toBe(0)
        ->and(ComptePdf::query()->count())->toBe(0);
});

test('une réponse qui n\'est pas du JSON est un échec', function (): void {
    uneCible(SIREN_PDF_UN);
    rneAvecBilans([SIREN_PDF_UN => MockResponse::make('<html>maintenance</html>', 200)]);

    expect(telechargerLesBilans())->toBe(1)
        ->and(ComptePdf::query()->count())->toBe(0);
});

test('une réponse vide, ou une liste de bilans qui n\'en est pas une, est un échec', function (MockResponse $reponse): void {
    uneCible(SIREN_PDF_UN);
    rneAvecBilans([SIREN_PDF_UN => $reponse]);

    expect(telechargerLesBilans())->toBe(1)
        ->and(ComptePdf::query()->count())->toBe(0);
})->with([
    'corps vide' => [MockResponse::make('', 200)],
    'bilans en objet' => [MockResponse::make(['bilans' => ['un' => ['id' => 'un', 'dateCloture' => '2025-12-31']]])],
    'bilans en texte' => [MockResponse::make(['bilans' => 'aucun'])],
]);

test('un bilan à la date illisible est écarté, sans empêcher de garder le bon', function (): void {
    uneCible(SIREN_PDF_UN);
    rneAvecBilans(
        [SIREN_PDF_UN => ['bilans' => [unBilan('illisible', 'abc'), unBilan('vide', ''), unBilan('recent', '2025-12-31')]]],
        ['recent' => unePdf('%PDF-recent')],
    );

    expect(telechargerLesBilans())->toBe(0)
        ->and(ComptePdf::query()->sole()->bilan_id)->toBe('recent');
});

test('un SIREN que le RNE ignore passe sans échec', function (): void {
    uneCible(SIREN_PDF_UN);
    rneAvecBilans([]);

    expect(telechargerLesBilans())->toBe(0);
});

test('une cible que le RNE ignore depuis moins de 30 jours n\'est pas redemandée', function (): void {
    uneCible(SIREN_PDF_UN);
    RneEntreprise::query()->create(['siren' => SIREN_PDF_UN, 'rne_introuvable_le' => Date::now()->subDays(29)]);
    rneAvecBilans([]);

    expect(telechargerLesBilans())->toBe(0)
        ->and(appelsRne(ListerDocuments::class))->toBe(0);

    RneEntreprise::query()->update(['rne_introuvable_le' => Date::now()->subDays(31)]);
    rneAvecBilans([]);

    expect(telechargerLesBilans())->toBe(0)
        ->and(appelsRne(ListerDocuments::class))->toBe(1);
});

test('une entreprise qui n\'est pas une cible n\'est pas lue', function (): void {
    uneCible(SIREN_PDF_UN, false);
    rneAvecBilans([SIREN_PDF_UN => ['bilans' => [unBilan('recent', '2025-12-31')]]], ['recent' => unePdf()]);

    expect(telechargerLesBilans())->toBe(0)
        ->and(appelsRne(ListerDocuments::class))->toBe(0)
        ->and(ComptePdf::query()->count())->toBe(0);
});

test('un bilan déjà gardé n\'est pas téléchargé de nouveau', function (): void {
    uneCible(SIREN_PDF_UN);
    rneAvecBilans([SIREN_PDF_UN => ['bilans' => [unBilan('recent', '2025-12-31')]]], ['recent' => unePdf()]);

    telechargerLesBilans();
    telechargerLesBilans();

    expect(ComptePdf::query()->count())->toBe(1)
        ->and(appelsRne(ListerDocuments::class))->toBe(2)
        ->and(appelsRne(TelechargerBilan::class))->toBe(1);
});

test('un nouveau dépôt se garde à côté de l\'ancien bilan', function (): void {
    uneCible(SIREN_PDF_UN);
    rneAvecBilans([SIREN_PDF_UN => ['bilans' => [unBilan('premier', '2024-12-31')]]], ['premier' => unePdf(), 'second' => unePdf()]);
    telechargerLesBilans();

    rneAvecBilans([SIREN_PDF_UN => ['bilans' => [unBilan('premier', '2024-12-31'), unBilan('second', '2025-12-31')]]], ['second' => unePdf()]);
    telechargerLesBilans();

    expect(ComptePdf::query()->orderBy('id')->pluck('bilan_id')->all())->toBe(['premier', 'second']);
});

test('un bilan gardé que l\'INPI marque deleted sort de la copie : fichier, montants pdf et état', function (): void {
    $entreprise = uneCible(SIREN_PDF_UN);
    rneAvecBilans([SIREN_PDF_UN => ['bilans' => [unBilan('recent', '2025-12-31')]]], ['recent' => unePdf()]);
    telechargerLesBilans();

    $exercice = FinancialData::query()->create([
        'siren' => SIREN_PDF_UN,
        'company_id' => $entreprise->id,
        'fiscal_year' => 2025,
        'fiscal_year_end' => '2025-12-31',
        'revenue' => 1000,
        'revenue_source' => 'pdf',
        'revenue_maj_le' => '2026-11-01 00:00:00',
        'profit' => 50,
        'profit_source' => 'pdf',
        'profit_maj_le' => '2026-11-01 00:00:00',
        'total_assets' => 900,
        'bilan_source' => 'inpi_stock',
        'bilan_maj_le' => '2026-11-01 00:00:00',
    ]);

    rneAvecBilans([SIREN_PDF_UN => ['bilans' => [unBilan('recent', '2025-12-31', true)]]]);
    expect(telechargerLesBilans())->toBe(0);

    $exercice->refresh();

    expect(ComptePdf::query()->sole()->etat)->toBe('supprime')
        ->and(Storage::disk('entreprises')->allFiles())->toBe([])
        ->and($exercice->revenue)->toBeNull()
        ->and($exercice->revenue_source)->toBeNull()
        ->and($exercice->revenue_maj_le)->toBeNull()
        ->and($exercice->profit)->toBeNull()
        ->and($exercice->total_assets)->toBe(900)
        ->and($exercice->bilan_source)->toBe('inpi_stock')
        ->and(appelsRne(TelechargerBilan::class))->toBe(0);
});

test('un bilan deleted déjà sorti de la copie n\'est pas ressorti', function (): void {
    uneCible(SIREN_PDF_UN);
    rneAvecBilans([SIREN_PDF_UN => ['bilans' => [unBilan('recent', '2025-12-31')]]], ['recent' => unePdf()]);
    telechargerLesBilans();
    rneAvecBilans([SIREN_PDF_UN => ['bilans' => [unBilan('recent', '2025-12-31', true)]]]);
    telechargerLesBilans();

    $miseAJour = ComptePdf::query()->sole()->updated_at;
    Date::setTestNow('2026-11-29 12:00:00');
    telechargerLesBilans();

    expect(ComptePdf::query()->sole()->updated_at->equalTo($miseAJour))->toBeTrue();
});

test('un téléchargement refusé est un échec compté, sans ligne ni fichier, et les autres cibles passent', function (): void {
    uneCible(SIREN_PDF_UN);
    uneCible(SIREN_PDF_DEUX);
    rneAvecBilans([
        SIREN_PDF_UN => ['bilans' => [unBilan('absent', '2025-12-31')]],
        SIREN_PDF_DEUX => ['bilans' => [unBilan('present', '2025-12-31')]],
    ], ['present' => unePdf()]);

    expect(telechargerLesBilans())->toBe(1)
        ->and(ComptePdf::query()->pluck('bilan_id')->all())->toBe(['present'])
        ->and(Storage::disk('entreprises')->allFiles())->toBe(['bilans/'.SIREN_PDF_DEUX.'/present.pdf']);
});

test('un fichier qui n\'est pas un PDF est refusé', function (): void {
    uneCible(SIREN_PDF_UN);
    rneAvecBilans(
        [SIREN_PDF_UN => ['bilans' => [unBilan('recent', '2025-12-31')]]],
        ['recent' => MockResponse::make('<html>', 200, ['Content-Type' => 'text/html'])],
    );

    expect(telechargerLesBilans())->toBe(1)
        ->and(ComptePdf::query()->count())->toBe(0)
        ->and(Storage::disk('entreprises')->allFiles())->toBe([]);
});

test('un identifiant de bilan qui sortirait du dossier n\'est pas suivi', function (): void {
    uneCible(SIREN_PDF_UN);
    rneAvecBilans([SIREN_PDF_UN => ['bilans' => [unBilan('../../evasion', '2025-12-31')]]], ['../../evasion' => unePdf()]);

    expect(telechargerLesBilans())->toBe(0)
        ->and(appelsRne(TelechargerBilan::class))->toBe(0)
        ->and(ComptePdf::query()->count())->toBe(0);
});

test('un SIREN mal formé est compté à part, sans appel', function (): void {
    uneCible('123456789');
    rneAvecBilans([]);

    expect(telechargerLesBilans())->toBe(0)
        ->and(appelsRne(ListerDocuments::class))->toBe(0);
});

test('la limite borne les cibles lues, et le passage suivant reprend à la clé', function (): void {
    uneCible(SIREN_PDF_UN);
    uneCible(SIREN_PDF_DEUX);
    uneCible(SIREN_PDF_TROIS);
    rneAvecBilans([
        SIREN_PDF_UN => ['bilans' => [unBilan('un', '2025-12-31')]],
        SIREN_PDF_DEUX => ['bilans' => [unBilan('deux', '2025-12-31')]],
        SIREN_PDF_TROIS => ['bilans' => [unBilan('trois', '2025-12-31')]],
    ], ['un' => unePdf(), 'deux' => unePdf(), 'trois' => unePdf()]);

    telechargerLesBilans('2');
    expect(ComptePdf::query()->orderBy('id')->pluck('bilan_id')->all())->toBe(['un', 'deux']);

    telechargerLesBilans('2');
    expect(ComptePdf::query()->orderBy('id')->pluck('bilan_id')->all())->toBe(['un', 'deux', 'trois']);
});

test('une coupure du RNE arrête le passage, qui reprend à la même cible', function (): void {
    uneCible(SIREN_PDF_UN);
    uneCible(SIREN_PDF_DEUX);
    $deuxieme = Company::query()->where('siren', SIREN_PDF_DEUX)->sole();
    rneAvecBilans([
        SIREN_PDF_UN => ['bilans' => [unBilan('un', '2025-12-31')]],
        SIREN_PDF_DEUX => MockResponse::make([], 401),
    ], ['un' => unePdf(), 'deux' => unePdf()]);

    expect(telechargerLesBilans())->toBe(1)
        ->and(ComptePdf::query()->pluck('bilan_id')->all())->toBe(['un'])
        ->and(TacheAvancement::query()->where('tache', TACHE_TELECHARGER)->value('position'))->toBe((string) Company::query()->where('siren', SIREN_PDF_UN)->value('id'));

    rneAvecBilans([SIREN_PDF_DEUX => ['bilans' => [unBilan('deux', '2025-12-31')]]], ['deux' => unePdf()]);

    expect(telechargerLesBilans())->toBe(0)
        ->and(ComptePdf::query()->where('company_id', $deuxieme->id)->value('bilan_id'))->toBe('deux')
        ->and(appelsRne(ListerDocuments::class))->toBe(1);
});

test('une limite qui n\'est pas un entier positif est un échec, sans appel', function (): void {
    uneCible(SIREN_PDF_UN);
    rneAvecBilans([]);

    expect(telechargerLesBilans('0'))->toBe(1)
        ->and(appelsRne(ListerDocuments::class))->toBe(0);
});
