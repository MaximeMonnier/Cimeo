<?php

use App\Domaines\Commun\Regles\MotsDeDirection;
use App\Domaines\Dirigeants\Regles\Mandat;
use App\Domaines\Scores\Ecriture\LectureSignaux;
use App\Domaines\Scores\Regles\Signaux\AgeDuDirigeant;
use App\Domaines\Scores\Regles\Signaux\Anciennete;
use App\Domaines\Scores\Regles\Signaux\ChangementDeCapital;
use App\Domaines\Scores\Regles\Signaux\ChangementDeSiege;
use App\Domaines\Scores\Regles\Signaux\ChangementsDeDirection;
use App\Domaines\Scores\Regles\Signaux\DernierExercice;
use App\Domaines\Scores\Regles\Signaux\DissolutionAmiable;
use App\Domaines\Scores\Regles\Signaux\EffectifALaDate;
use App\Domaines\Scores\Regles\Signaux\Modification;
use App\Domaines\Scores\Regles\Signaux\Paliers;
use App\Domaines\Scores\Regles\Signaux\RetardDeDepot;
use App\Domaines\Scores\Regles\Signaux\SecteurNaf;
use App\Models\BodaccScan;
use App\Models\Company;
use App\Models\CompanyOfficer;
use App\Models\FinancialData;
use App\Models\HistoriqueTrancheEffectif;
use App\Models\SireneEntreprise;
use App\Models\Vente;
use App\Services\NafService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;

/*
 * Les signaux se lisent à une date : aucune valeur datée après elle n'entre dans le résultat (ADR-016).
 */
uses(RefreshDatabase::class);

const SIREN_SIGNAUX = '552100554';

function auJour(string $jour): CarbonImmutable
{
    return CarbonImmutable::parse($jour);
}

/**
 * @param  array<string, mixed>  $remplace
 */
function mandatDeDirection(array $remplace = []): CompanyOfficer
{
    return new CompanyOfficer($remplace + [
        'type' => Mandat::PERSONNE_PHYSIQUE,
        'role_code' => '73',
        'is_active' => true,
        'birth_date' => '1960-05-10',
    ]);
}

function modification(string $jour, string $texte): Modification
{
    return new Modification(Date::parse($jour), mb_strtolower($texte));
}

test('l\'âge est celui du dirigeant principal à la date lue, anniversaire compris', function (): void {
    $mandats = [mandatDeDirection(['appointment_date' => '2010-01-01'])];

    expect(AgeDuDirigeant::a($mandats, auJour('2024-11-30')))->toBe(64)
        ->and(AgeDuDirigeant::a($mandats, auJour('2025-05-09')))->toBe(64)
        ->and(AgeDuDirigeant::a($mandats, auJour('2025-05-10')))->toBe(65);
});

test('le dirigeant principal est celui en place à la date : un mandat commencé ou fini après elle ne compte pas', function (): void {
    $ancien = mandatDeDirection(['appointment_date' => '2005-01-01', 'removal_date' => '2024-07-01', 'is_active' => false, 'birth_date' => '1950-01-15']);
    $nouveau = mandatDeDirection(['appointment_date' => '2024-07-01', 'birth_date' => '1985-03-20']);

    expect(AgeDuDirigeant::a([$ancien, $nouveau], auJour('2024-03-01')))->toBe(74)
        ->and(AgeDuDirigeant::a([$ancien, $nouveau], auJour('2024-11-30')))->toBe(39)
        ->and(AgeDuDirigeant::a([$nouveau], auJour('2024-03-01')))->toBeNull();
});

test('un mandat terminé sans date de fin n\'est pas en place', function (): void {
    expect(AgeDuDirigeant::a([mandatDeDirection(['appointment_date' => '2010-01-01', 'is_active' => false])], auJour('2024-11-30')))->toBeNull();
});

test('un liquidateur, une naissance inconnue ou un âge hors bornes ne donnent aucun âge', function (array $mandat): void {
    expect(AgeDuDirigeant::a([mandatDeDirection($mandat)], auJour('2024-11-30')))->toBeNull();
})->with([
    'liquidateur' => [['role_code' => '99', 'role_type' => 'legal']],
    'naissance inconnue' => [['birth_date' => null]],
    'trop jeune' => [['birth_date' => '2015-01-01']],
    'trop âgé' => [['birth_date' => '1900-01-01']],
]);

test('les changements de direction comptent chaque jour une fois, sur deux ans seulement', function (): void {
    $mandats = [
        mandatDeDirection(['appointment_date' => '2024-03-01', 'removal_date' => '2023-12-31']),
        mandatDeDirection(['appointment_date' => '2020-01-01']),
        mandatDeDirection(['appointment_date' => '2025-02-01']),
    ];
    $modifications = [
        modification('2024-03-01', 'Changement de gérant'),
        modification('2024-09-15', 'Nomination d\'un nouveau PRÉSIDENT'),
        modification('2024-10-01', 'Transfert du siège'),
        modification('2025-01-10', 'Changement de gérant'),
    ];

    expect(ChangementsDeDirection::sur24Mois($mandats, $modifications, auJour('2024-11-30')))->toBe(3)
        ->and(ChangementsDeDirection::sur24Mois($mandats, $modifications, auJour('2025-06-30')))->toBe(5);
});

test('capital, siège et dissolution se lisent dans les modifications des deux ans, avant la date seulement', function (): void {
    $modifications = [
        modification('2024-06-01', 'Modification du capital social'),
        modification('2024-07-01', 'Transfert du SIÈGE social'),
        modification('2025-02-01', 'Dissolution anticipée'),
        modification('2021-01-01', 'Liquidation amiable'),
    ];
    $au = auJour('2024-11-30');

    expect(ChangementDeCapital::a($modifications, $au))->toBeTrue()
        ->and(ChangementDeSiege::a($modifications, $au))->toBeTrue()
        ->and(DissolutionAmiable::a($modifications, $au))->toBeFalse()
        ->and(DissolutionAmiable::a($modifications, auJour('2025-02-01')))->toBeTrue()
        ->and(ChangementDeCapital::a($modifications, auJour('2026-12-01')))->toBeFalse();
});

test('le retard de dépôt compte les mois au-delà d\'un an depuis le dernier exercice connu à la date', function (): void {
    $clotures = [Date::parse('2021-12-31'), Date::parse('2022-12-31'), Date::parse('2023-12-31')];

    expect(RetardDeDepot::mois($clotures, auJour('2024-11-30')))->toBe(0)
        ->and(RetardDeDepot::mois([Date::parse('2021-12-31'), Date::parse('2022-12-31')], auJour('2024-11-30')))->toBe(10)
        ->and(RetardDeDepot::mois([Date::parse('2020-12-31')], auJour('2024-11-30')))->toBe(34)
        ->and(RetardDeDepot::mois([Date::parse('2025-12-31')], auJour('2024-11-30')))->toBeNull()
        ->and(RetardDeDepot::mois([], auJour('2024-11-30')))->toBeNull();
});

test('la tranche d\'effectif se lit à la date et sa baisse sur deux ans', function (): void {
    $historique = [
        new HistoriqueTrancheEffectif(['tranche_effectif' => '21', 'debut_le' => '2020-01-01', 'fin_le' => '2023-01-01']),
        new HistoriqueTrancheEffectif(['tranche_effectif' => '12', 'debut_le' => '2023-01-01', 'fin_le' => '2025-01-01']),
        new HistoriqueTrancheEffectif(['tranche_effectif' => '03', 'debut_le' => '2025-01-01', 'fin_le' => null]),
    ];

    expect(EffectifALaDate::tranche($historique, auJour('2024-11-30')))->toBe('12')
        ->and(EffectifALaDate::tranche($historique, auJour('2019-01-01')))->toBeNull()
        ->and(EffectifALaDate::baisse($historique, auJour('2024-11-30')))->toBeTrue()
        ->and(EffectifALaDate::baisse($historique, auJour('2022-06-30')))->toBeFalse()
        ->and(EffectifALaDate::baisse($historique, auJour('2026-01-01')))->toBeTrue()
        ->and(EffectifALaDate::baisse($historique, auJour('2021-06-30')))->toBeNull();
});

test('le dernier exercice est le plus récent clos avant la date, pas celui au plus grand CA', function (): void {
    $exercices = [
        new FinancialData(['fiscal_year_end' => '2022-12-31', 'revenue' => 900]),
        new FinancialData(['fiscal_year_end' => '2023-12-31', 'revenue' => 200]),
        new FinancialData(['fiscal_year_end' => '2024-12-31', 'revenue' => 300]),
    ];

    expect(DernierExercice::avant($exercices, auJour('2024-11-30'))->revenue)->toBe(200)
        ->and(DernierExercice::avant($exercices, auJour('2025-01-01'))->revenue)->toBe(300)
        ->and(DernierExercice::avant($exercices, auJour('2021-01-01')))->toBeNull();
});

test('une date de création hors bornes est ignorée, la suivante prend sa place (R18)', function (): void {
    $au = auJour('2024-11-30');

    expect(Anciennete::enAnnees([Date::parse('2000-06-01')], $au))->toBe(24)
        ->and(Anciennete::enAnnees([Date::parse('1900-01-01'), Date::parse('2010-12-01')], $au))->toBe(13)
        ->and(Anciennete::enAnnees([Date::parse('2030-01-01'), null], $au))->toBeNull()
        ->and(Anciennete::enAnnees([Date::parse('1900-01-01')], $au))->toBeNull()
        ->and(Anciennete::enAnnees([], $au))->toBeNull();
});

test('le secteur est la famille NAF du code, pointé ou non', function (): void {
    $naf = resolve(NafService::class);

    expect(SecteurNaf::famille($naf, '47.11Z'))->toBeString()->toBe(SecteurNaf::famille($naf, '4711Z'))
        ->and(SecteurNaf::famille($naf, null))->toBeNull();
});

test('un signal lu au 2024-11-30 ignore toute valeur datée après', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_SIGNAUX, 'creation_date' => '1900-01-01', 'naf_code' => '47.11Z', 'legal_form' => '5710', 'fermee_le' => null]);
    SireneEntreprise::query()->forceCreate(['siren' => SIREN_SIGNAUX, 'date_creation' => '2000-06-01', 'categorie_juridique' => '5710', 'code_naf' => '47.11Z', 'imported_at' => '2026-11-01 00:00:00']);

    CompanyOfficer::factory()->create(['company_id' => $entreprise->id, 'siren' => SIREN_SIGNAUX, 'type' => Mandat::PERSONNE_PHYSIQUE, 'role_code' => '73', 'birth_date' => '1960-05-10', 'appointment_date' => '2010-01-01', 'is_active' => true, 'dirigeants_source' => 'rne']);
    CompanyOfficer::factory()->create(['company_id' => $entreprise->id, 'siren' => SIREN_SIGNAUX, 'type' => Mandat::PERSONNE_PHYSIQUE, 'role_code' => '73', 'birth_date' => '1990-01-01', 'appointment_date' => '2025-03-01', 'is_active' => true, 'dirigeants_source' => 'rne']);

    foreach ([['2024-06-01', 'Modification du capital et changement de gérant'], ['2025-01-10', 'Dissolution anticipée et transfert du siège']] as [$jour, $texte]) {
        BodaccScan::factory()->create(['siren' => SIREN_SIGNAUX, 'type_annonce' => 'modification', 'date_publication' => $jour, 'bodacc_raw' => ['fields' => ['modificationsgenerales' => $texte]]]);
    }

    foreach (['2023-12-31' => [200, 50], '2024-12-31' => [900, -400]] as $cloture => [$ca, $resultat]) {
        FinancialData::factory()->create(['company_id' => $entreprise->id, 'siren' => SIREN_SIGNAUX, 'fiscal_year_end' => $cloture, 'revenue' => $ca, 'profit' => $resultat]);
    }

    HistoriqueTrancheEffectif::query()->create(['siren' => SIREN_SIGNAUX, 'tranche_effectif' => '12', 'source' => 'sirene', 'debut_le' => '2023-01-01', 'fin_le' => '2025-01-01']);
    HistoriqueTrancheEffectif::query()->create(['siren' => SIREN_SIGNAUX, 'tranche_effectif' => '03', 'source' => 'sirene', 'debut_le' => '2025-01-01', 'fin_le' => null]);
    Vente::query()->create(['siren' => SIREN_SIGNAUX, 'preuve' => Vente::PRESSE, 'vendue_le' => '2025-02-01', 'reference' => 'article-1']);

    $avant = LectureSignaux::lire([SIREN_SIGNAUX], auJour('2024-11-30'))[SIREN_SIGNAUX];
    $apres = LectureSignaux::lire([SIREN_SIGNAUX], auJour('2025-06-30'))[SIREN_SIGNAUX];

    expect($avant->age)->toBe(64)
        ->and($avant->chiffreAffaires)->toBe(200)
        ->and($avant->resultat)->toBe(50)
        ->and($avant->tranche)->toBe('12')
        ->and($avant->anciennete)->toBe(24)
        ->and($avant->changementDeCapital)->toBeTrue()
        ->and($avant->changementsDeDirection)->toBe(1)
        ->and($avant->dissolutionAmiable)->toBeFalse()
        ->and($avant->changementDeSiege)->toBeFalse()
        ->and($avant->ventes)->toBe([])
        ->and($avant->enActivite)->toBeTrue()
        ->and($avant->societeDeDetention)->toBeFalse()
        ->and($avant->famille)->toBeString()
        ->and($apres->age)->toBe(65)
        ->and($apres->chiffreAffaires)->toBe(900)
        ->and($apres->tranche)->toBe('03')
        ->and($apres->dissolutionAmiable)->toBeTrue()
        ->and($apres->changementDeSiege)->toBeTrue()
        ->and($apres->ventes)->toHaveCount(1);
});

test('un SIREN que la base ne connaît pas rend une entrée vide, hors activité', function (): void {
    $lue = LectureSignaux::lire(['732829320'], auJour('2024-11-30'))['732829320'];

    expect($lue->enActivite)->toBeFalse()
        ->and($lue->age)->toBeNull()
        ->and($lue->tranche)->toBeNull()
        ->and($lue->chiffreAffaires)->toBeNull()
        ->and($lue->retardDeDepotEnMois)->toBeNull()
        ->and($lue->anciennete)->toBeNull()
        ->and($lue->ventes)->toBe([])
        ->and(Paliers::de($lue))->toMatchArray([
            'effectif' => Paliers::INCONNU,
            'baisse d\'effectif sur 24 mois' => Paliers::INCONNU,
            'chiffre d\'affaires' => Paliers::INCONNU,
        ]);
});

test('les mots de direction se lisent dans tout texte, sans tenir compte de la casse', function (): void {
    expect(MotsDeDirection::dans('Nomination d\'un nouveau GÉRANT'))->toBeTrue()
        ->and(MotsDeDirection::dans('Changement de représentant permanent'))->toBeTrue()
        ->and(MotsDeDirection::dans('Transfert du siège'))->toBeFalse();
});
