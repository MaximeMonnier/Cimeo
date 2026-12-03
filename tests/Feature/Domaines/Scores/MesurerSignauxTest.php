<?php

use App\Domaines\Dirigeants\Regles\Mandat;
use App\Domaines\Scores\Regles\PopulationVendeur;
use App\Domaines\Scores\Regles\Signaux\MesureDesSignaux;
use App\Models\BodaccScan;
use App\Models\Company;
use App\Models\CompanyOfficer;
use App\Models\HistoriqueTrancheEffectif;
use App\Models\SireneEntreprise;
use App\Models\Vente;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;

/*
 * `scores:mesurer-signaux` : taux de vente à 24 mois de chaque signal, par preuve (ADR-016).
 */
uses(RefreshDatabase::class);

/**
 * Une entreprise du stock, employeuse (tranche 12) depuis 2023.
 *
 * @param  array<string, mixed>  $stock
 */
function entrepriseMesuree(string $siren, array $stock = [], bool $dansLeStock = true): void
{
    if ($dansLeStock) {
        SireneEntreprise::query()->forceCreate($stock + [
            'siren' => $siren, 'categorie_juridique' => '5710', 'code_naf' => '47.11Z', 'est_employeur' => true,
            'tranche_effectif' => '12', 'imported_at' => '2026-11-01 00:00:00',
        ]);
    }

    HistoriqueTrancheEffectif::query()->create(['siren' => $siren, 'tranche_effectif' => '12', 'source' => 'sirene', 'debut_le' => '2023-01-01', 'fin_le' => null]);
}

function venteMesuree(string $siren, string $preuve, string $jour): void
{
    Vente::query()->create(['siren' => $siren, 'preuve' => $preuve, 'vendue_le' => $jour, 'reference' => $preuve.'-'.$siren.'-'.$jour]);
}

function mesurerAu(string $jour): string
{
    Artisan::call('scores:mesurer-signaux', ['--au' => $jour]);

    return Artisan::output();
}

function jeuMesure(): void
{
    entrepriseMesuree('111111111');
    entrepriseMesuree('222222222');
    entrepriseMesuree('333333333');
    entrepriseMesuree('444444444');
    entrepriseMesuree('555555555');
    entrepriseMesuree('666666666', ['categorie_juridique' => '6540']);
    entrepriseMesuree('777777777');
    entrepriseMesuree('888888888', dansLeStock: false);
    Company::factory()->create(['siren' => '888888888', 'naf_code' => '47.11Z', 'legal_form' => '5710', 'creation_date' => '2015-01-01', 'fermee_le' => '2025-04-15']);

    // Une modification de capital avant la date lue, et une après : la seconde n'existe pas encore.
    BodaccScan::factory()->create(['siren' => '111111111', 'type_annonce' => 'modification', 'date_publication' => '2024-06-01', 'bodacc_raw' => ['fields' => ['modificationsgenerales' => 'Modification du capital']]]);
    BodaccScan::factory()->create(['siren' => '222222222', 'type_annonce' => 'modification', 'date_publication' => '2025-01-10', 'bodacc_raw' => ['fields' => ['modificationsgenerales' => 'Modification du capital']]]);

    venteMesuree('111111111', Vente::PRESSE, '2025-03-01');
    venteMesuree('222222222', Vente::FONDS, '2025-05-01');
    venteMesuree('555555555', Vente::PRESSE, '2024-06-01');
    venteMesuree('666666666', Vente::PRESSE, '2025-03-01');
    venteMesuree('777777777', Vente::PRESSE, '2027-03-01');
    venteMesuree('888888888', Vente::TRIBUNAL, '2025-03-01');
}

test('la mesure compte la population au jour lu, par preuve', function (): void {
    jeuMesure();

    $sortie = mesurerAu('2024-11-30');
    [$toutes, $presseEtTribunal] = explode('== presse et tribunal seuls', $sortie);

    expect($sortie)->toContain('Mesure au 2024-11-30, ventes publiées jusqu\'au 2026-11-30')
        ->and($toutes)->toContain("population\t\t6\t3\t50.00\t1.00")
        ->and($toutes)->toContain("changement de capital\toui\t1\t1\t100.00\t2.00")
        ->and($toutes)->toContain("changement de capital\tnon\t5\t2\t40.00\t0.80")
        ->and($presseEtTribunal)->toContain("population\t\t6\t2\t33.33\t1.00")
        ->and($presseEtTribunal)->toContain("changement de capital\toui\t1\t1\t100.00\t3.00");
});

test('la population écarte la société de détention, la vente de moins de deux ans et les ventes hors horizon', function (): void {
    jeuMesure();

    $sortie = mesurerAu('2024-11-30');

    // 7 employeurs du stock et 1 entreprise fermée depuis, moins la SCI (666…) et la vente de juin 2024 (555…).
    expect($sortie)->toContain("population\t\t6\t3")
        // 777… vend en 2027 : hors des 24 mois, elle reste dans la population sans avoir vendu.
        ->and($sortie)->toContain("effectif\t10 a 49\t6\t3")
        ->and($sortie)->toContain('Exclus par motif : '.PopulationVendeur::A_VENDU.' 1, '.PopulationVendeur::DETENTION.' 1');
});

test('le jour de son anniversaire, le dirigeant a son nouvel âge', function (): void {
    entrepriseMesuree('111111111');
    CompanyOfficer::factory()->create([
        'company_id' => null, 'siren' => '111111111', 'type' => Mandat::PERSONNE_PHYSIQUE, 'role_code' => '73',
        'birth_date' => '1964-11-30', 'appointment_date' => '2010-01-01', 'is_active' => true, 'dirigeants_source' => 'rne',
    ]);

    expect(mesurerAu('2024-11-30'))->toContain("age du dirigeant\t60 a 69 ans\t1")
        ->and(mesurerAu('2024-11-29'))->toContain("age du dirigeant\t55 a 59 ans\t1");
});

test('une entreprise fermée depuis la date lue reste dans la population de ce jour', function (): void {
    jeuMesure();

    // Au 2025-02-01, 888… (fermée le 15 avril) est encore là : 111…, 222…, 333…, 444…, 777… et elle.
    // Au 2025-04-30 elle a fermé, et 111… vend depuis moins de deux ans : restent 222…, 333…, 444…, 777….
    expect(mesurerAu('2025-02-01'))->toContain("population\t\t6")
        ->and(mesurerAu('2025-04-30'))->toContain("population\t\t4");
});

test('une unité qui employait à la date lue est mesurée, même sans salarié aujourd\'hui', function (): void {
    SireneEntreprise::query()->forceCreate([
        'siren' => '999999999', 'categorie_juridique' => '5710', 'code_naf' => '47.11Z', 'est_employeur' => false,
        'tranche_effectif' => 'NN', 'imported_at' => '2026-11-01 00:00:00',
    ]);
    HistoriqueTrancheEffectif::query()->create(['siren' => '999999999', 'tranche_effectif' => '12', 'source' => 'sirene', 'debut_le' => '2023-01-01', 'fin_le' => '2025-06-01']);

    expect(mesurerAu('2024-11-30'))->toContain("population\t\t1\t0")
        ->and(mesurerAu('2025-12-01'))->not->toContain("population\t\t1");
});

test('la mesure n\'écrit rien en base', function (): void {
    jeuMesure();
    $ventes = Vente::query()->count();
    $historique = HistoriqueTrancheEffectif::query()->count();

    mesurerAu('2024-11-30');

    expect(Vente::query()->count())->toBe($ventes)
        ->and(HistoriqueTrancheEffectif::query()->count())->toBe($historique);
});

test('sans jour donné, la mesure part du jour qui précède de 24 mois aujourd\'hui', function (): void {
    Date::setTestNow('2026-12-02 10:00:00');
    CarbonImmutable::setTestNow('2026-12-02 10:00:00');

    Artisan::call('scores:mesurer-signaux');

    expect(Artisan::output())->toContain('Mesure au 2024-12-02, ventes publiées jusqu\'au 2026-12-02');
});

test('un jour mal écrit est un échec, sans mesure', function (string $jour): void {
    expect(Artisan::call('scores:mesurer-signaux', ['--au' => $jour]))->toBe(1)
        ->and(Artisan::output())->not->toContain('== toutes');
})->with(['2024/11/30', '30-11-2024', '2024-13-45', 'hier']);

test('un horizon qui dépasse aujourd\'hui est signalé', function (): void {
    Date::setTestNow('2026-12-02 10:00:00');
    CarbonImmutable::setTestNow('2026-12-02 10:00:00');

    expect(mesurerAu('2025-06-01'))->toContain('après aujourd\'hui');
});

test('les paliers d\'un même signal sortent ensemble, après la population', function (): void {
    $mesure = new MesureDesSignaux;
    $mesure->ajouter(['age' => '60 a 64 ans', 'effectif' => '1 a 9'], false);
    $mesure->ajouter(['age' => 'inconnu', 'effectif' => '1 a 9'], true);

    expect(array_map(fn (array $ligne): string => $ligne['signal'].'/'.$ligne['palier'], $mesure->lignes()))
        ->toBe(['population/', 'age/60 a 64 ans', 'age/inconnu', 'effectif/1 a 9']);
});
