<?php

use App\Domaines\Commun\AppelsExternes\InpiFichiers\TransportFtp;
use App\Domaines\Commun\Fichiers\DisqueEntreprises;
use App\Models\Company;
use App\Models\CompanyOfficer;
use App\Models\RneEntreprise;
use App\Models\SireneEntreprise;
use App\Models\TacheAvancement;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\Support\AppelsExternes\TransportFtpEssai;
use Tests\Support\RnePayload;
use Tests\Support\StocksInpiEssai;

/*
 * Stock des formalités du RNE (ADR-015, § Fichiers de l'INPI) : fiches lues en flux, périmètre
 * suivi seul, fiche mal formée comptée, reprise à l'entrée suivante, stock déjà lu ignoré.
 */

uses(RefreshDatabase::class);

const STOCK_RNE_ENTREPRISE = '552100554';
const STOCK_RNE_EMPLOYEUR = '443061841';
const STOCK_RNE_HORS_PERIMETRE = '356000000';
const STOCK_RNE_MAL_FORMEE = '404833048';
const STOCK_RNE_RELUE = '732829320';

beforeEach(function (): void {
    Date::setTestNow('2026-11-30 10:00:00');
    Sleep::fake(syncWithCarbon: true);
    Storage::fake(DisqueEntreprises::NOM);
    config([
        'services.inpi_fichiers.utilisateur' => 'utilisateur-essai',
        'services.inpi_fichiers.mot_de_passe' => 'mot-de-passe-essai',
    ]);

    Company::factory()->create(['siren' => STOCK_RNE_ENTREPRISE]);
    Company::factory()->create(['siren' => STOCK_RNE_MAL_FORMEE]);
    Company::factory()->create(['siren' => STOCK_RNE_RELUE]);
    SireneEntreprise::query()->create(['siren' => STOCK_RNE_EMPLOYEUR, 'est_employeur' => true]);
});

/**
 * Deux entrées : la première porte une entreprise, un employeur et un SIREN hors du périmètre ;
 * la seconde une fiche mal formée et une entreprise que l'API a relue après le stock.
 */
function stockDesFormalites(): TransportFtpEssai
{
    $malFormee = StocksInpiEssai::ficheRne(STOCK_RNE_MAL_FORMEE, []);
    $malFormee['formality']['content'] = [];

    $transport = new TransportFtpEssai([StocksInpiEssai::FORMALITES => StocksInpiEssai::archive([
        'stock_000001.json' => [
            StocksInpiEssai::ficheRne(STOCK_RNE_ENTREPRISE, [RnePayload::pouvoir('DURAND', ['Alice'], '30')], 25000),
            StocksInpiEssai::ficheRne(STOCK_RNE_EMPLOYEUR, [RnePayload::pouvoir('MARTIN', ['Paul'], '73')]),
            StocksInpiEssai::ficheRne(STOCK_RNE_HORS_PERIMETRE, [RnePayload::pouvoir('LEROY', ['Anne'], '30')]),
        ],
        'stock_000002.json' => [
            $malFormee,
            StocksInpiEssai::ficheRne(STOCK_RNE_RELUE, [RnePayload::pouvoir('PETIT', ['Luc'], '30')]),
        ],
    ])]);
    app()->instance(TransportFtp::class, $transport);

    return $transport;
}

/** @return list<string> les SIREN qui ont un mandat `rne`, triés */
function sirensAvecMandatRne(): array
{
    return CompanyOfficer::query()->where('dirigeants_source', 'rne')->orderBy('siren')->pluck('siren')->all();
}

test('les fiches du périmètre suivi s\'écrivent, datées du stock ; une fiche mal formée est un échec compté', function (): void {
    stockDesFormalites();

    expect(Artisan::call('dirigeants:charger-stock-rne'))->toBe(1);

    $mandat = CompanyOfficer::query()->where('siren', STOCK_RNE_ENTREPRISE)->sole();

    expect(sirensAvecMandatRne())->toBe([STOCK_RNE_EMPLOYEUR, STOCK_RNE_ENTREPRISE, STOCK_RNE_RELUE])
        ->and($mandat->name)->toContain('DURAND')
        ->and($mandat->dirigeants_maj_le->toDateString())->toBe('2026-03-04')
        ->and(RneEntreprise::query()->where('siren', STOCK_RNE_ENTREPRISE)->value('capital'))->toBe(25000)
        ->and(CompanyOfficer::query()->where('siren', STOCK_RNE_HORS_PERIMETRE)->exists())->toBeFalse()
        ->and(CompanyOfficer::query()->where('siren', STOCK_RNE_MAL_FORMEE)->exists())->toBeFalse()
        ->and(Artisan::output())->toContain('traités : 3, échecs : 1')
        ->toContain('fiches hors du périmètre suivi : 1')
        ->and(TacheAvancement::query()->where('tache', 'dirigeants:charger-stock-rne')->value('position'))->toBe(StocksInpiEssai::FORMALITES.'|fini')
        ->and(Storage::disk(DisqueEntreprises::NOM)->allFiles())->toBe([]);
});

test('un stock déjà chargé n\'est ni retéléchargé ni relu, et aucun fichier du jeu ne reste sur le disque', function (): void {
    $transport = stockDesFormalites();
    TacheAvancement::query()->create(['tache' => 'dirigeants:charger-stock-rne', 'position' => StocksInpiEssai::FORMALITES.'|fini']);
    // Restes d'un passage tué avant sa fin : ils ne doivent pas s'accumuler.
    Storage::disk(DisqueEntreprises::NOM)->put('inpi/'.StocksInpiEssai::FORMALITES, 'reste');
    Storage::disk(DisqueEntreprises::NOM)->put('inpi/'.StocksInpiEssai::FORMALITES.'.partiel', 'reste');
    Storage::disk(DisqueEntreprises::NOM)->put('inpi/'.StocksInpiEssai::COMPTES, 'autre jeu');

    expect(Artisan::call('dirigeants:charger-stock-rne'))->toBe(0)
        ->and(Artisan::output())->toContain('déjà chargé')
        ->and(array_column($transport->echanges, 0))->toBe(['lister'])
        ->and(sirensAvecMandatRne())->toBe([])
        ->and(Storage::disk(DisqueEntreprises::NOM)->allFiles())->toBe(['inpi/'.StocksInpiEssai::COMPTES]);
});

test('un SIREN que l\'API a relu depuis la date du stock garde sa lecture', function (): void {
    stockDesFormalites();
    RneEntreprise::query()->create(['siren' => STOCK_RNE_RELUE, 'capital' => 900, 'rne_source' => 'rne', 'rne_maj_le' => '2026-05-01 08:00:00']);

    Artisan::call('dirigeants:charger-stock-rne');

    expect(sirensAvecMandatRne())->toBe([STOCK_RNE_EMPLOYEUR, STOCK_RNE_ENTREPRISE])
        ->and(RneEntreprise::query()->where('siren', STOCK_RNE_RELUE)->value('capital'))->toBe(900)
        ->and(Artisan::output())->toContain('SIREN relus par l\'API depuis le stock, gardés : 1');
});

test('un passage s\'arrête après sa durée et le suivant reprend à l\'entrée d\'après, sans retélécharger', function (): void {
    $transport = stockDesFormalites();
    // Chaque écriture fait passer une heure : le premier passage s'arrête après sa première entrée.
    Event::listen(TransactionCommitted::class, fn () => Date::setTestNow(Date::now()->addHour()));

    expect(Artisan::call('dirigeants:charger-stock-rne', ['--minutes' => 60]))->toBe(0)
        ->and(Artisan::output())->toContain('1 entrées lues sur 2')
        ->and(sirensAvecMandatRne())->toBe([STOCK_RNE_EMPLOYEUR, STOCK_RNE_ENTREPRISE])
        ->and(TacheAvancement::query()->where('tache', 'dirigeants:charger-stock-rne')->value('position'))->toBe(StocksInpiEssai::FORMALITES.'|1')
        ->and(Storage::disk(DisqueEntreprises::NOM)->allFiles())->toBe(['inpi/'.StocksInpiEssai::FORMALITES]);

    Event::forget(TransactionCommitted::class);

    expect(Artisan::call('dirigeants:charger-stock-rne'))->toBe(1)
        ->and(sirensAvecMandatRne())->toBe([STOCK_RNE_EMPLOYEUR, STOCK_RNE_ENTREPRISE, STOCK_RNE_RELUE])
        ->and(array_column($transport->echanges, 0))->toBe(['lister', 'telecharger', 'lister']);
});

test('une entrée au JSON coupé garde les fiches lues avant la coupure, compte un échec, et la lecture passe à la suivante', function (): void {
    $avantLaCoupure = json_encode(StocksInpiEssai::ficheRne(STOCK_RNE_EMPLOYEUR, [RnePayload::pouvoir('MARTIN', ['Paul'], '73')]));
    app()->instance(TransportFtp::class, new TransportFtpEssai([StocksInpiEssai::FORMALITES => StocksInpiEssai::archive([
        'stock_000001.json' => '['.$avantLaCoupure.', {"formality": {"siren": "55210',
        'stock_000002.json' => [StocksInpiEssai::ficheRne(STOCK_RNE_ENTREPRISE, [RnePayload::pouvoir('DURAND', ['Alice'], '30')])],
    ])]));

    expect(Artisan::call('dirigeants:charger-stock-rne'))->toBe(1)
        ->and(sirensAvecMandatRne())->toBe([STOCK_RNE_EMPLOYEUR, STOCK_RNE_ENTREPRISE])
        ->and(Artisan::output())->toContain('traités : 2, échecs : 1');
});

test('un stock nouveau supprime l\'archive du précédent avant d\'être téléchargé, puis lui-même une fois lu', function (): void {
    $transport = stockDesFormalites();
    TacheAvancement::query()->create(['tache' => 'dirigeants:charger-stock-rne', 'position' => 'stock_RNE_formalites_NIVEAU1_20250101_1400.zip|3']);
    Storage::disk(DisqueEntreprises::NOM)->put('inpi/stock_RNE_formalites_NIVEAU1_20250101_1400.zip', 'ancien');
    Storage::disk(DisqueEntreprises::NOM)->put('inpi/stock_RNE_formalites_NIVEAU1_20250101_1400.zip.partiel', 'ancien entamé');
    Storage::disk(DisqueEntreprises::NOM)->put('inpi/'.StocksInpiEssai::COMPTES, 'autre jeu');
    $auTelechargement = [];
    $transport->auTelechargement = function () use (&$auTelechargement): void {
        $auTelechargement = Storage::disk(DisqueEntreprises::NOM)->allFiles();
    };

    Artisan::call('dirigeants:charger-stock-rne');

    expect(sirensAvecMandatRne())->toBe([STOCK_RNE_EMPLOYEUR, STOCK_RNE_ENTREPRISE, STOCK_RNE_RELUE])
        ->and($auTelechargement)->toBe(['inpi/'.StocksInpiEssai::COMPTES])
        ->and(Storage::disk(DisqueEntreprises::NOM)->allFiles())->toBe(['inpi/'.StocksInpiEssai::COMPTES]);
});

test('une archive à la bonne taille mais illisible est supprimée, puis retéléchargée au passage suivant', function (): void {
    $transport = new TransportFtpEssai([StocksInpiEssai::FORMALITES => 'pas une archive']);
    app()->instance(TransportFtp::class, $transport);

    expect(Artisan::call('dirigeants:charger-stock-rne'))->toBe(1)
        ->and(Storage::disk(DisqueEntreprises::NOM)->allFiles())->toBe([]);

    Artisan::call('dirigeants:charger-stock-rne');

    expect(array_column($transport->echanges, 0))->toBe(['lister', 'telecharger', 'lister', 'telecharger']);
});

test('une durée qui n\'est pas un entier positif est un échec, sans appel', function (): void {
    $transport = stockDesFormalites();

    expect(Artisan::call('dirigeants:charger-stock-rne', ['--minutes' => '0']))->toBe(1)
        ->and($transport->echanges)->toBe([]);
});
