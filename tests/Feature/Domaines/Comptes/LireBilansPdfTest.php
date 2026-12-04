<?php

use App\Domaines\Commun\AppelsExternes\Claude\CreerLot;
use App\Domaines\Commun\AppelsExternes\Claude\LireLot;
use App\Domaines\Commun\AppelsExternes\Claude\LireResultats;
use App\Domaines\Comptes\Ecriture\MontantsPdf;
use App\Domaines\Comptes\Regles\MontantsLus;
use App\Models\Company;
use App\Models\ComptePdf;
use App\Models\FinancialData;
use App\Models\TacheAvancement;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

/**
 * `comptes:lire-bilans-pdf` : lecture par lots des bilans en PDF des cibles, écriture de leurs
 * montants en complément `pdf` de `financial_data` (ADR-014, ADR-015).
 */
uses(RefreshDatabase::class);

const TACHE_LIRE = 'comptes:lire-bilans-pdf';
const LOT_OUVERT = 'msgbatch_ouvert';
const LOT_SUIVANT = 'msgbatch_suivant';
const ADRESSE_DES_RESULTATS = 'https://api.anthropic.com/v1/messages/batches/msgbatch_ouvert/results';
const SIREN_LU_UN = '100000009';
const SIREN_LU_DEUX = '100000017';

beforeEach(function (): void {
    Date::setTestNow('2026-11-29 10:00:00');
    Sleep::fake(syncWithCarbon: true);
    Storage::fake('entreprises');
    config(['services.anthropic.key' => 'cle-de-test']);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

function entrepriseCible(string $siren = SIREN_LU_UN, bool $cible = true): Company
{
    return Company::factory()->create(['siren' => $siren, 'is_target' => $cible]);
}

function bilanAlire(Company $entreprise, string $cloture = '2025-12-31', ?string $bilan = null, string $etat = 'a_lire'): ComptePdf
{
    $bilan ??= 'bilan-'.Str::lower(Str::random(8));
    Storage::disk('entreprises')->put("bilans/{$entreprise->siren}/{$bilan}.pdf", (string) file_get_contents(base_path('tests/Support/bilan-essai.pdf')));

    return ComptePdf::query()->create([
        'siren' => $entreprise->siren,
        'company_id' => $entreprise->id,
        'bilan_id' => $bilan,
        'date_cloture' => $cloture,
        'etat' => $etat,
    ]);
}

/**
 * @param  array<string, mixed>  $surcharges
 * @return array<string, mixed>
 */
function entreeLue(array $surcharges = []): array
{
    return $surcharges + [
        'date_cloture' => '2025-12-31',
        'unite' => 'euros',
        'chiffre_affaires' => 1_200_000,
        'resultat_net' => -45_000,
        'total_bilan' => 800_000,
        'capitaux_propres' => 150_000,
    ];
}

/**
 * @param  array<string, mixed>  $entree
 * @return array<string, mixed>
 */
function ligneLue(ComptePdf $pdf, array $entree): array
{
    return [
        'custom_id' => (string) $pdf->id,
        'result' => ['type' => 'succeeded', 'message' => ['content' => [
            ['type' => 'thinking', 'thinking' => '', 'signature' => 'signature'],
            ['type' => 'text', 'text' => (string) json_encode($entree)],
        ]]],
    ];
}

/**
 * @param  array<string, mixed>  $ligne
 * @return array<string, mixed>
 */
function ligneDeType(ComptePdf $pdf, string $type): array
{
    return ['custom_id' => (string) $pdf->id, 'result' => ['type' => $type]];
}

/**
 * Une ligne en erreur, enveloppée comme l'API la rend.
 *
 * @return array<string, mixed>
 */
function ligneEnErreur(ComptePdf $pdf, string $type, string $message): array
{
    return ['custom_id' => (string) $pdf->id, 'result' => ['type' => 'errored', 'error' => ['type' => 'error', 'error' => ['type' => $type, 'message' => $message]]]];
}

/**
 * L'API simulée : l'état du lot ouvert, ses résultats, et le lot créé ensuite.
 *
 * @param  list<array<string, mixed>>  $lignes
 */
function claudeRepondLots(array $lignes = [], string $statut = 'ended', int $statutLot = 200): MockClient
{
    MockClient::destroyGlobal();

    return MockClient::global([
        LireLot::class => MockResponse::make(
            ['id' => LOT_OUVERT, 'processing_status' => $statut, 'results_url' => $statut === 'ended' ? ADRESSE_DES_RESULTATS : null],
            $statutLot,
        ),
        LireResultats::class => MockResponse::make(
            implode("\n", array_map(fn (array $ligne): string => (string) json_encode($ligne), $lignes))."\n",
            200,
            ['Content-Type' => 'application/binary'],
        ),
        CreerLot::class => MockResponse::make(['id' => LOT_SUIVANT, 'processing_status' => 'in_progress']),
    ]);
}

function lotOuvert(): void
{
    TacheAvancement::query()->updateOrCreate(['tache' => TACHE_LIRE], ['position' => LOT_OUVERT]);
}

function lireLesBilans(): int
{
    return Artisan::call(TACHE_LIRE);
}

function lotPosition(): ?string
{
    return TacheAvancement::query()->where('tache', TACHE_LIRE)->value('position');
}

/**
 * @return list<array<string, mixed>> les demandes du lot créé, dans l'ordre
 */
function demandesEnvoyees(): array
{
    foreach (MockClient::getGlobal()->getRecordedResponses() as $reponse) {
        if ($reponse->getRequest() instanceof CreerLot) {
            return $reponse->getRequest()->body()->all()['requests'];
        }
    }

    return [];
}

function appelsClaude(string $requete): int
{
    return count(array_filter(MockClient::getGlobal()->getRecordedResponses(), fn ($reponse): bool => $reponse->getRequest() instanceof $requete));
}

// ─── Envoi d'un lot ────────────────────────────────────────────────────────────

test('sans lot ouvert, les bilans à lire des cibles partent en un lot, PDF joint en base64', function (): void {
    $premiere = bilanAlire(entrepriseCible(SIREN_LU_UN), bilan: 'un');
    $seconde = bilanAlire(entrepriseCible(SIREN_LU_DEUX), bilan: 'deux');
    $nonCible = bilanAlire(entrepriseCible('732829320', false), bilan: 'pas-une-cible');
    bilanAlire(Company::query()->where('siren', SIREN_LU_UN)->sole(), '2024-12-31', 'deja-lu', 'lu');
    claudeRepondLots();

    expect(lireLesBilans())->toBe(0);

    $demandes = demandesEnvoyees();
    $contenu = $demandes[0]['params']['messages'][0]['content'][0];

    expect(array_column($demandes, 'custom_id'))->toBe([(string) $premiere->id, (string) $seconde->id])
        ->and($demandes[0]['params']['model'])->toBe('claude-sonnet-5-5')
        ->and($demandes[0]['params'])->not->toHaveKeys(['tools', 'tool_choice'])
        ->and($demandes[0]['params']['output_config']['format']['type'])->toBe('json_schema')
        ->and($demandes[0]['params']['output_config']['format']['schema']['additionalProperties'])->toBeFalse()
        ->and($contenu['type'])->toBe('document')
        ->and($contenu['source']['media_type'])->toBe('application/pdf')
        ->and(base64_decode($contenu['source']['data']))->toBe((string) file_get_contents(base_path('tests/Support/bilan-essai.pdf')))
        ->and(lotPosition())->toBe(LOT_SUIVANT)
        ->and(ComptePdf::query()->where('etat', 'a_lire')->count())->toBe(2)
        ->and($nonCible->refresh()->etat)->toBe('supprime')
        ->and(Storage::disk('entreprises')->exists('bilans/732829320/pas-une-cible.pdf'))->toBeFalse()
        ->and(FinancialData::query()->count())->toBe(0)
        ->and(appelsClaude(LireLot::class))->toBe(0);
});

test('le lot est plafonné au nombre de PDF de la configuration, les premiers d\'abord', function (): void {
    $entreprise = entrepriseCible();
    $premiers = [bilanAlire($entreprise, '2023-12-31', 'a'), bilanAlire($entreprise, '2024-12-31', 'b')];
    bilanAlire($entreprise, '2025-12-31', 'c');
    config(['services.anthropic.pdf_par_lot' => 2]);
    claudeRepondLots();

    lireLesBilans();

    expect(array_column(demandesEnvoyees(), 'custom_id'))->toBe([(string) $premiers[0]->id, (string) $premiers[1]->id]);
});

test('sans bilan à lire, aucun lot n\'est créé', function (): void {
    entrepriseCible();
    claudeRepondLots();

    expect(lireLesBilans())->toBe(0)
        ->and(appelsClaude(CreerLot::class))->toBe(0)
        ->and(lotPosition())->toBeNull();
});

test('un fichier absent ou trop lourd est refusé, compté en échec, et ne part pas', function (): void {
    $entreprise = entrepriseCible();
    $absent = bilanAlire($entreprise, bilan: 'absent');
    Storage::disk('entreprises')->delete("bilans/{$entreprise->siren}/absent.pdf");
    $lourd = bilanAlire($entreprise, bilan: 'lourd');
    Storage::disk('entreprises')->put("bilans/{$entreprise->siren}/lourd.pdf", str_repeat('x', 20 * 1024 * 1024 + 1));
    $bon = bilanAlire($entreprise, bilan: 'bon');
    claudeRepondLots();

    expect(lireLesBilans())->toBe(1)
        ->and($absent->refresh()->etat)->toBe('refuse')
        ->and($lourd->refresh()->etat)->toBe('refuse')
        ->and(Storage::disk('entreprises')->exists("bilans/{$entreprise->siren}/lourd.pdf"))->toBeFalse()
        ->and(array_column(demandesEnvoyees(), 'custom_id'))->toBe([(string) $bon->id]);
});

// ─── Lot ouvert ────────────────────────────────────────────────────────────────

test('un lot encore en cours ne fait rien : ni écriture, ni nouveau lot, ni échec', function (): void {
    $pdf = bilanAlire(entrepriseCible());
    bilanAlire(entrepriseCible(SIREN_LU_DEUX));
    lotOuvert();
    claudeRepondLots(statut: 'in_progress');

    expect(lireLesBilans())->toBe(0)
        ->and(lotPosition())->toBe(LOT_OUVERT)
        ->and(appelsClaude(CreerLot::class))->toBe(0)
        ->and(appelsClaude(LireResultats::class))->toBe(0)
        ->and($pdf->refresh()->etat)->toBe('a_lire')
        ->and(FinancialData::query()->count())->toBe(0);
});

test('un lot terminé écrit les montants en complément pdf, sur valeur vide seulement', function (): void {
    $entreprise = entrepriseCible();
    $pdf = bilanAlire($entreprise);
    $exercice = FinancialData::query()->create([
        'siren' => $entreprise->siren,
        'company_id' => $entreprise->id,
        'fiscal_year' => 2025,
        'fiscal_year_end' => '2025-12-31',
        'revenue' => 1_000_000,
        'compte_resultat_source' => 'ratios_bce_inpi',
        'compte_resultat_maj_le' => '2026-10-01 00:00:00',
        'source' => 'ratios_bce_inpi',
    ]);
    lotOuvert();
    claudeRepondLots([ligneLue($pdf, entreeLue())]);

    expect(lireLesBilans())->toBe(0);

    $exercice->refresh();

    expect(FinancialData::query()->count())->toBe(1)
        ->and($exercice->revenue)->toBe(1_000_000)
        ->and($exercice->revenue_source)->toBeNull()
        ->and($exercice->profit)->toBe(-45_000)
        ->and($exercice->profit_source)->toBe('pdf')
        ->and($exercice->profit_maj_le->toDateTimeString())->toBe('2026-11-29 10:00:00')
        ->and($exercice->total_assets)->toBe(800_000)
        ->and($exercice->total_assets_source)->toBe('pdf')
        ->and($exercice->equity)->toBe(150_000)
        ->and($exercice->equity_source)->toBe('pdf')
        ->and($exercice->source)->toBe('ratios_bce_inpi')
        ->and($pdf->refresh()->etat)->toBe('lu')
        ->and(lotPosition())->toBeNull()
        ->and(Storage::disk('entreprises')->allFiles())->toBe(["bilans/{$entreprise->siren}/{$pdf->bilan_id}.pdf"]);
});

test('l\'exercice que financial_data ne connaît pas est créé, puis complété', function (): void {
    $entreprise = entrepriseCible();
    $pdf = bilanAlire($entreprise);
    lotOuvert();
    claudeRepondLots([ligneLue($pdf, entreeLue())]);

    lireLesBilans();

    $exercice = FinancialData::query()->sole();

    expect($exercice->siren)->toBe($entreprise->siren)
        ->and($exercice->company_id)->toBe($entreprise->id)
        ->and($exercice->fiscal_year)->toBe(2025)
        ->and($exercice->fiscal_year_end->toDateString())->toBe('2025-12-31')
        ->and($exercice->source)->toBe('pdf')
        ->and($exercice->compte_resultat_source)->toBeNull()
        ->and($exercice->revenue)->toBe(1_200_000)
        ->and($exercice->revenue_source)->toBe('pdf')
        ->and($exercice->equity_source)->toBe('pdf');
});

test('une ligne de même clôture écrite avant l\'entreprise est complétée, non doublée, et reçoit l\'entreprise', function (): void {
    $entreprise = entrepriseCible();
    $pdf = bilanAlire($entreprise);
    $ancienne = FinancialData::query()->create(['siren' => $entreprise->siren, 'fiscal_year' => 2025, 'fiscal_year_end' => '2025-12-31', 'source' => 'datainfogreffe']);
    lotOuvert();
    claudeRepondLots([ligneLue($pdf, entreeLue())]);

    lireLesBilans();

    $ancienne->refresh();

    expect(FinancialData::query()->count())->toBe(1)
        ->and($ancienne->company_id)->toBe($entreprise->id)
        ->and($ancienne->revenue)->toBe(1_200_000);
});

test('une clôture plus tardive de la même année tient l\'année : rien n\'est écrit, le bilan est lu', function (): void {
    $entreprise = entrepriseCible();
    $pdf = bilanAlire($entreprise, '2025-06-30');
    $longue = FinancialData::query()->create(['siren' => $entreprise->siren, 'company_id' => $entreprise->id, 'fiscal_year' => 2025, 'fiscal_year_end' => '2025-12-31', 'revenue' => 500]);
    lotOuvert();
    claudeRepondLots([ligneLue($pdf, entreeLue(['date_cloture' => '2025-06-30']))]);

    expect(lireLesBilans())->toBe(0)
        ->and(FinancialData::query()->count())->toBe(1)
        ->and($longue->refresh()->fiscal_year_end->toDateString())->toBe('2025-12-31')
        ->and($longue->revenue)->toBe(500)
        ->and($longue->equity)->toBeNull()
        ->and($pdf->refresh()->etat)->toBe('lu');
});

test('un bilan de même clôture qu\'une ligne de l\'ancien code, sous une clôture plus tardive de la même année : rien n\'est écrit, la ligne plus ancienne s\'efface', function (): void {
    $entreprise = entrepriseCible();
    $pdf = bilanAlire($entreprise, '2025-06-30');
    FinancialData::query()->create(['siren' => $entreprise->siren, 'company_id' => $entreprise->id, 'fiscal_year' => 2025, 'fiscal_year_end' => '2025-06-30', 'revenue' => 300]);
    $longue = FinancialData::query()->create(['siren' => $entreprise->siren, 'company_id' => $entreprise->id, 'fiscal_year' => 2025, 'fiscal_year_end' => '2025-12-31', 'revenue' => 500]);
    lotOuvert();
    claudeRepondLots([ligneLue($pdf, entreeLue(['date_cloture' => '2025-06-30']))]);

    expect(lireLesBilans())->toBe(0)
        ->and(FinancialData::query()->sole())->id->toBe($longue->id)->revenue->toBe(500)->equity->toBeNull()
        ->and($pdf->refresh()->etat)->toBe('lu');
});

test('un bilan plus tardif reprend la ligne d\'une clôture plus ancienne de la même année, sans garder ses montants', function (): void {
    $entreprise = entrepriseCible();
    $pdf = bilanAlire($entreprise);
    $courte = FinancialData::query()->create([
        'siren' => $entreprise->siren,
        'company_id' => $entreprise->id,
        'fiscal_year' => 2025,
        'fiscal_year_end' => '2025-06-30',
        'revenue' => 500,
        'ebitda' => 50,
        'compte_resultat_source' => 'ratios_bce_inpi',
        'compte_resultat_maj_le' => '2026-10-01 00:00:00',
        'equity' => 7,
        'equity_source' => 'pdf',
        'equity_maj_le' => '2026-10-01 00:00:00',
        'source' => 'ratios_bce_inpi',
    ]);
    lotOuvert();
    claudeRepondLots([ligneLue($pdf, entreeLue())]);

    expect(lireLesBilans())->toBe(0);

    expect(FinancialData::query()->count())->toBe(1)
        ->and($courte->refresh()->fiscal_year_end->toDateString())->toBe('2025-12-31')
        ->and($courte->revenue)->toBe(1_200_000)
        ->and($courte->revenue_source)->toBe('pdf')
        ->and($courte->ebitda)->toBeNull()
        ->and($courte->compte_resultat_source)->toBeNull()
        ->and($courte->equity)->toBe(150_000)
        ->and($courte->source)->toBe('pdf')
        ->and($pdf->refresh()->etat)->toBe('lu');
});

test('un bilan plus tardif reprend une ligne DataInfogreffe plus ancienne sans garder ses montants sans source', function (): void {
    $entreprise = entrepriseCible();
    $pdf = bilanAlire($entreprise);
    $courte = FinancialData::query()->create([
        'siren' => $entreprise->siren,
        'company_id' => $entreprise->id,
        'fiscal_year' => 2025,
        'fiscal_year_end' => '2025-06-30',
        'revenue' => 500,
        'total_assets' => 777,
        'source' => 'datainfogreffe',
    ]);
    lotOuvert();
    claudeRepondLots([ligneLue($pdf, entreeLue(['total_bilan' => null]))]);

    lireLesBilans();

    expect($courte->refresh()->fiscal_year_end->toDateString())->toBe('2025-12-31')
        ->and($courte->revenue)->toBe(1_200_000)
        ->and($courte->revenue_source)->toBe('pdf')
        ->and($courte->total_assets)->toBeNull()
        ->and($courte->source)->toBe('pdf');
});

test('un montant absent du PDF reste vide : un compte confidentiel ne porte pas le compte de résultat', function (): void {
    $pdf = bilanAlire(entrepriseCible());
    lotOuvert();
    claudeRepondLots([ligneLue($pdf, entreeLue(['chiffre_affaires' => null, 'resultat_net' => null]))]);

    lireLesBilans();

    $exercice = FinancialData::query()->sole();

    expect($exercice->revenue)->toBeNull()
        ->and($exercice->revenue_source)->toBeNull()
        ->and($exercice->profit)->toBeNull()
        ->and($exercice->total_assets)->toBe(800_000)
        ->and($exercice->equity)->toBe(150_000);
});

test('des montants en milliers d\'euros sont convertis en euros', function (): void {
    $pdf = bilanAlire(entrepriseCible());
    lotOuvert();
    claudeRepondLots([ligneLue($pdf, entreeLue(['unite' => 'milliers_euros', 'chiffre_affaires' => 1200, 'resultat_net' => -45, 'total_bilan' => 800.4, 'capitaux_propres' => 150]))]);

    lireLesBilans();

    $exercice = FinancialData::query()->sole();

    expect([$exercice->revenue, $exercice->profit, $exercice->total_assets, $exercice->equity])->toBe([1_200_000, -45_000, 800_400, 150_000]);
});

test('une date de clôture différente de celle du bilan est refusée, comptée en échec, sans écriture', function (): void {
    $pdf = bilanAlire(entrepriseCible());
    lotOuvert();
    claudeRepondLots([ligneLue($pdf, entreeLue(['date_cloture' => '2024-12-31']))]);

    expect(lireLesBilans())->toBe(1)
        ->and($pdf->refresh()->etat)->toBe('refuse')
        ->and(Storage::disk('entreprises')->allFiles())->toBe([])
        ->and(FinancialData::query()->count())->toBe(0)
        ->and(lotPosition())->toBeNull();
});

test('un bilan refusé n\'est jamais relu automatiquement', function (): void {
    $pdf = bilanAlire(entrepriseCible());
    lotOuvert();
    claudeRepondLots([ligneLue($pdf, entreeLue(['date_cloture' => '2024-12-31']))]);
    lireLesBilans();

    claudeRepondLots();
    lireLesBilans();

    expect($pdf->refresh()->etat)->toBe('refuse')
        ->and(appelsClaude(CreerLot::class))->toBe(0);
});

test('un résultat en erreur est refusé ; expiré ou annulé, le bilan repart au lot suivant', function (): void {
    $entreprise = entrepriseCible();
    $enErreur = bilanAlire($entreprise);
    $expire = bilanAlire($entreprise, '2024-12-31');
    $annule = bilanAlire($entreprise, '2023-12-31');
    lotOuvert();
    claudeRepondLots([ligneDeType($enErreur, 'errored'), ligneDeType($expire, 'expired'), ligneDeType($annule, 'canceled')]);

    expect(lireLesBilans())->toBe(1)
        ->and($enErreur->refresh()->etat)->toBe('refuse')
        ->and($expire->refresh()->etat)->toBe('a_lire')
        ->and($annule->refresh()->etat)->toBe('a_lire')
        ->and(array_column(demandesEnvoyees(), 'custom_id'))->toBe([(string) $expire->id, (string) $annule->id])
        ->and(lotPosition())->toBe(LOT_SUIVANT);
});

test('un résultat qui n\'est pas du JSON, ou sans aucun montant, ou d\'unité inconnue, est refusé', function (?array $entree): void {
    $pdf = bilanAlire(entrepriseCible());
    lotOuvert();
    claudeRepondLots([$entree === null
        ? ['custom_id' => (string) $pdf->id, 'result' => ['type' => 'succeeded', 'message' => ['content' => [['type' => 'text', 'text' => 'Désolé.']]]]]
        : ligneLue($pdf, entreeLue($entree))]);

    expect(lireLesBilans())->toBe(1)
        ->and($pdf->refresh()->etat)->toBe('refuse')
        ->and(FinancialData::query()->count())->toBe(0);
})->with([
    'pas du JSON' => [null],
    'aucun montant' => [['chiffre_affaires' => null, 'resultat_net' => null, 'total_bilan' => null, 'capitaux_propres' => null]],
    'unité inconnue' => [['unite' => 'dollars']],
    'montant en texte' => [['chiffre_affaires' => '1 200 000']],
]);

test('un résultat dont le bilan n\'est plus à lire, ou inconnu, est ignoré', function (): void {
    $entreprise = entrepriseCible();
    $dejaLu = bilanAlire($entreprise, bilan: 'lu', etat: 'lu');
    $supprime = bilanAlire($entreprise, '2024-12-31', 'supprime', 'supprime');
    lotOuvert();
    claudeRepondLots([ligneLue($dejaLu, entreeLue()), ligneLue($supprime, entreeLue(['date_cloture' => '2024-12-31'])), ['custom_id' => '9999', 'result' => ['type' => 'succeeded']]]);

    expect(lireLesBilans())->toBe(0)
        ->and(FinancialData::query()->count())->toBe(0)
        ->and($supprime->refresh()->etat)->toBe('supprime');
});

test('une ligne de résultats sans identifiant de bilan est un échec, comme une ligne illisible', function (): void {
    $pdf = bilanAlire(entrepriseCible());
    lotOuvert();
    claudeRepondLots([ligneLue($pdf, entreeLue()), ['custom_id' => 'x', 'result' => []], ['result' => []]]);

    expect(lireLesBilans())->toBe(1)
        ->and(Artisan::output())->toContain('lignes de résultats illisibles : 2')
        ->and($pdf->refresh()->etat)->toBe('lu');
});

test('le résultat d\'une entreprise qui n\'est plus une cible n\'est pas écrit : fichier supprimé, ses montants restent', function (): void {
    $entreprise = entrepriseCible(cible: false);
    $pdf = bilanAlire($entreprise);
    $ancien = FinancialData::query()->create(['siren' => $entreprise->siren, 'company_id' => $entreprise->id, 'fiscal_year' => 2025, 'fiscal_year_end' => '2025-12-31', 'revenue' => 7, 'revenue_source' => 'pdf', 'revenue_maj_le' => '2026-10-01 00:00:00']);
    lotOuvert();
    claudeRepondLots([ligneLue($pdf, entreeLue())]);

    expect(lireLesBilans())->toBe(0)
        ->and($ancien->refresh()->revenue)->toBe(7)
        ->and($ancien->equity)->toBeNull()
        ->and($pdf->refresh()->etat)->toBe('supprime')
        ->and(Storage::disk('entreprises')->allFiles())->toBe([]);
});

test('un lot que l\'API ignore est un échec, et ses bilans repartent au lot suivant', function (): void {
    $pdf = bilanAlire(entrepriseCible());
    lotOuvert();
    claudeRepondLots(statutLot: 404);

    expect(lireLesBilans())->toBe(1)
        ->and($pdf->refresh()->etat)->toBe('a_lire')
        ->and(array_column(demandesEnvoyees(), 'custom_id'))->toBe([(string) $pdf->id])
        ->and(lotPosition())->toBe(LOT_SUIVANT);
});

test('des résultats que l\'API a retirés sont un échec : le lot est perdu, ses bilans repartent', function (): void {
    $pdf = bilanAlire(entrepriseCible());
    lotOuvert();
    claudeRepondLots([ligneLue($pdf, entreeLue())]);
    MockClient::getGlobal()->addResponse(MockResponse::make(['error' => ['type' => 'not_found_error']], 404), LireResultats::class);

    expect(lireLesBilans())->toBe(1)
        ->and($pdf->refresh()->etat)->toBe('a_lire')
        ->and(array_column(demandesEnvoyees(), 'custom_id'))->toBe([(string) $pdf->id])
        ->and(lotPosition())->toBe(LOT_SUIVANT);
});

test('des résultats refusés autrement qu\'en 404 gardent le lot ouvert : il ne se renvoie pas, déjà payé', function (): void {
    $pdf = bilanAlire(entrepriseCible());
    lotOuvert();
    claudeRepondLots([ligneLue($pdf, entreeLue())]);
    MockClient::getGlobal()->addResponse(MockResponse::make(['error' => ['type' => 'permission_error']], 403), LireResultats::class);

    expect(lireLesBilans())->toBe(1)
        ->and(lotPosition())->toBe(LOT_OUVERT)
        ->and(appelsClaude(CreerLot::class))->toBe(0)
        ->and($pdf->refresh()->etat)->toBe('a_lire');
});

test('après un lot lu, les bilans restants partent dans le lot suivant, au même passage', function (): void {
    $entreprise = entrepriseCible();
    $lu = bilanAlire($entreprise, '2024-12-31');
    $restant = bilanAlire($entreprise, '2025-12-31');
    lotOuvert();
    claudeRepondLots([ligneLue($lu, entreeLue(['date_cloture' => '2024-12-31']))]);

    lireLesBilans();

    expect($lu->refresh()->etat)->toBe('lu')
        ->and(array_column(demandesEnvoyees(), 'custom_id'))->toBe([(string) $restant->id])
        ->and(lotPosition())->toBe(LOT_SUIVANT);
});

test('les résultats se lisent une fois : un passage relu n\'écrit rien de plus', function (): void {
    $pdf = bilanAlire(entrepriseCible());
    lotOuvert();
    claudeRepondLots([ligneLue($pdf, entreeLue())]);
    lireLesBilans();
    $premier = FinancialData::query()->sole()->updated_at;

    Date::setTestNow('2026-11-29 12:00:00');
    lotOuvert();
    claudeRepondLots([ligneLue($pdf, entreeLue(['chiffre_affaires' => 1]))]);
    lireLesBilans();

    $exercice = FinancialData::query()->sole();

    expect($exercice->revenue)->toBe(1_200_000)
        ->and($exercice->updated_at->equalTo($premier))->toBeTrue();
});

test('une clôture que l\'entreprise porte sous un autre SIREN ne bloque ni l\'entreprise ni le lot', function (): void {
    $entreprise = entrepriseCible();
    $pdf = bilanAlire($entreprise);
    $autre = bilanAlire(entrepriseCible(SIREN_LU_DEUX), bilan: 'autre');
    $sansEntreprise = FinancialData::query()->create(['siren' => $entreprise->siren, 'fiscal_year' => 2025, 'fiscal_year_end' => '2025-12-31']);
    $autreSiren = FinancialData::query()->create(['siren' => '999999999', 'company_id' => $entreprise->id, 'fiscal_year' => 2025, 'fiscal_year_end' => '2025-12-31']);
    lotOuvert();
    claudeRepondLots([ligneLue($pdf, entreeLue()), ligneLue($autre, entreeLue())]);

    expect(lireLesBilans())->toBe(0)
        ->and($sansEntreprise->refresh()->company_id)->toBe($entreprise->id)
        ->and($sansEntreprise->equity)->toBe(150_000)
        ->and($autreSiren->refresh()->equity)->toBeNull()
        ->and($pdf->refresh()->etat)->toBe('lu')
        ->and($autre->refresh()->etat)->toBe('lu')
        ->and(lotPosition())->toBeNull();
});

test('une écriture refusée par la base refuse ce bilan, compte l\'échec, et les autres résultats sont écrits', function (): void {
    $premier = bilanAlire(entrepriseCible());
    $second = bilanAlire(entrepriseCible(SIREN_LU_DEUX));
    $refusees = 0;
    FinancialData::saving(function (FinancialData $exercice) use (&$refusees): void {
        if ($exercice->siren === SIREN_LU_UN && $refusees++ === 0) {
            throw new QueryException('testing', 'insert', [], new Exception('index unique'));
        }
    });
    lotOuvert();
    claudeRepondLots([ligneLue($premier, entreeLue()), ligneLue($second, entreeLue())]);

    expect(lireLesBilans())->toBe(1)
        ->and($premier->refresh()->etat)->toBe('refuse')
        ->and($second->refresh()->etat)->toBe('lu')
        ->and(FinancialData::query()->pluck('siren')->all())->toBe([SIREN_LU_DEUX])
        ->and(lotPosition())->toBeNull();
});

test('une erreur de serveur de l\'API ne refuse pas le bilan : il repart au lot suivant', function (): void {
    $entreprise = entrepriseCible();
    $serveur = bilanAlire($entreprise);
    $requete = bilanAlire($entreprise, '2024-12-31');
    $limite = bilanAlire($entreprise, '2023-12-31');
    lotOuvert();
    claudeRepondLots([
        ligneEnErreur($limite, 'rate_limit_error', 'Trop vite'),
        ligneEnErreur($serveur, 'overloaded_error', 'Surcharge'),
        ligneEnErreur($requete, 'invalid_request_error', 'PDF illisible'),
    ]);

    expect(lireLesBilans())->toBe(1)
        ->and($serveur->refresh()->etat)->toBe('a_lire')
        ->and($requete->refresh()->etat)->toBe('refuse')
        ->and($limite->refresh()->etat)->toBe('a_lire')
        ->and(array_column(demandesEnvoyees(), 'custom_id'))->toBe([(string) $serveur->id, (string) $limite->id]);
});

test('une même erreur sur tout le lot ne refuse aucun bilan : la raison est écrite, ils repartent au lot suivant', function (): void {
    Log::spy();
    $entreprise = entrepriseCible();
    $premier = bilanAlire($entreprise);
    $second = bilanAlire($entreprise, '2024-12-31');
    lotOuvert();
    claudeRepondLots([
        ligneEnErreur($premier, 'invalid_request_error', 'tool_choice refusé'),
        ligneEnErreur($second, 'invalid_request_error', 'tool_choice refusé'),
    ]);

    expect(lireLesBilans())->toBe(1)
        ->and($premier->refresh()->etat)->toBe('a_lire')
        ->and($second->refresh()->etat)->toBe('a_lire')
        ->and(Storage::disk('entreprises')->exists("bilans/{$entreprise->siren}/{$premier->bilan_id}.pdf"))->toBeTrue()
        ->and(array_column(demandesEnvoyees(), 'custom_id'))->toBe([(string) $premier->id, (string) $second->id]);
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $contexte): bool => str_contains($contexte['motif'], 'invalid_request_error : tool_choice refusé'));
});

test('une erreur de serveur ou une ligne expirée dans le lot ne rompt pas l\'erreur commune des autres', function (): void {
    $entreprise = entrepriseCible();
    $premier = bilanAlire($entreprise);
    $second = bilanAlire($entreprise, '2024-12-31');
    $surcharge = bilanAlire($entreprise, '2023-12-31');
    $expire = bilanAlire($entreprise, '2022-12-31');
    lotOuvert();
    claudeRepondLots([
        ligneEnErreur($premier, 'invalid_request_error', 'tool_choice refusé'),
        ligneEnErreur($surcharge, 'overloaded_error', 'Surcharge'),
        ligneDeType($expire, 'expired'),
        ligneEnErreur($second, 'invalid_request_error', 'tool_choice refusé'),
    ]);

    expect(lireLesBilans())->toBe(1)
        ->and(ComptePdf::query()->where('etat', 'a_lire')->count())->toBe(4);
});

test('des erreurs de raisons différentes ne sont pas communes : chaque bilan est refusé', function (): void {
    $entreprise = entrepriseCible();
    $illisible = bilanAlire($entreprise);
    $tropLong = bilanAlire($entreprise, '2024-12-31');
    lotOuvert();
    claudeRepondLots([
        ligneEnErreur($illisible, 'invalid_request_error', 'PDF illisible'),
        ligneEnErreur($tropLong, 'invalid_request_error', 'Trop de pages'),
    ]);

    expect(lireLesBilans())->toBe(1)
        ->and($illisible->refresh()->etat)->toBe('refuse')
        ->and($tropLong->refresh()->etat)->toBe('refuse');
});

test('une lecture refusée écrit le stop_reason de la réponse', function (): void {
    Log::spy();
    $pdf = bilanAlire(entrepriseCible());
    lotOuvert();
    claudeRepondLots([['custom_id' => (string) $pdf->id, 'result' => ['type' => 'succeeded', 'message' => ['stop_reason' => 'max_tokens', 'content' => [['type' => 'text', 'text' => '{"date_cloture": "2025-']]]]]]);

    expect(lireLesBilans())->toBe(1)
        ->and($pdf->refresh()->etat)->toBe('refuse');
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $contexte): bool => $contexte['stop_reason'] === 'max_tokens');
});

test('une erreur propre à un bilan le refuse, avec sa raison écrite', function (): void {
    Log::spy();
    $entreprise = entrepriseCible();
    $illisible = bilanAlire($entreprise);
    $lu = bilanAlire($entreprise, '2024-12-31');
    lotOuvert();
    claudeRepondLots([ligneEnErreur($illisible, 'invalid_request_error', 'PDF illisible'), ligneLue($lu, entreeLue(['date_cloture' => '2024-12-31']))]);

    expect(lireLesBilans())->toBe(1)
        ->and($illisible->refresh()->etat)->toBe('refuse')
        ->and($lu->refresh()->etat)->toBe('lu');
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $contexte): bool => str_contains($contexte['motif'], 'invalid_request_error : PDF illisible') && $contexte['compte_pdf'] === $illisible->id);
});

test('une ligne de résultats illisible est un échec : son bilan sera payé une seconde fois', function (): void {
    $pdf = bilanAlire(entrepriseCible());
    lotOuvert();
    claudeRepondLots([ligneLue($pdf, entreeLue())]);
    MockClient::getGlobal()->addResponse(MockResponse::make("pas du json\n".json_encode(ligneLue($pdf, entreeLue()))."\n", 200, ['Content-Type' => 'application/binary']), LireResultats::class);

    expect(lireLesBilans())->toBe(1)
        ->and($pdf->refresh()->etat)->toBe('lu');
});

test('les colonnes que le PDF écrit et que sa suppression vide sont les mêmes', function (): void {
    expect(array_keys((new MontantsLus(1, 2, 3, 4))->parColonne()))->toBe(MontantsPdf::COLONNES);
});

// ─── Les chaînes ───────────────────────────────────────────────────────────────

// ─── Contrôle des montants lus ─────────────────────────────────────────────────

test('les montants lus se contrôlent : clôture, unité, limites', function (array $entree, ?array $attendu): void {
    $lus = MontantsLus::lire(entreeLue($entree), CarbonImmutable::parse('2025-12-31'));

    expect($lus?->parColonne())->toBe($attendu);
})->with([
    'euros' => [[], ['revenue' => 1_200_000, 'profit' => -45_000, 'total_assets' => 800_000, 'equity' => 150_000]],
    'zéro est un montant lu' => [['chiffre_affaires' => 0, 'resultat_net' => null, 'total_bilan' => null, 'capitaux_propres' => null], ['revenue' => 0]],
    'clôture illisible' => [['date_cloture' => '31/12/2025'], null],
    'unité absente' => [['unite' => null], null],
    'montant plus grand que mille milliards' => [['chiffre_affaires' => 1_000_000_000_001], null],
    'milliers qui dépassent le plafond' => [['unite' => 'milliers_euros', 'chiffre_affaires' => 2_000_000_000], null],
    'chiffre d\'affaires négatif' => [['chiffre_affaires' => -1], null],
    'total du bilan négatif' => [['total_bilan' => -1], null],
    'montant non numérique' => [['resultat_net' => 'perte'], null],
    'montant booléen' => [['resultat_net' => true], null],
]);
