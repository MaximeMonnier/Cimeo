<?php

use App\Domaines\Commun\AppelsExternes\Insee\LireEtablissement;
use App\Domaines\Commun\AppelsExternes\Insee\LireUniteLegale;
use App\Domaines\Commun\Comparaison\Banc;
use App\Domaines\Commun\Comparaison\Rapport;
use App\Domaines\Identite\Comparaison\ComparaisonIdentite;
use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Tests\Support\InseePayload;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Date::setTestNow('2026-11-21 10:00:00');
    Sleep::fake(syncWithCarbon: true);
    config(['services.insee.cle' => 'cle-de-test']);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/**
 * Colonnes que le nouveau code écrit d'après la réponse par défaut d'`InseePayload`.
 *
 * @return array<string, string>
 */
function identiteDeLInsee(): array
{
    return [
        'name' => 'EPICERIE DU PORT',
        'legal_form' => '5710',
        'category' => 'PME',
        'creation_date' => '2004-03-15',
        'naf_code' => '47.11B',
        'ape_label' => 'Commerce d\'alimentation générale',
        'status' => 'active',
        'address' => '12 B RUE DES QUAIS',
        'postal_code' => '13002',
        'city' => 'MARSEILLE',
    ];
}

/**
 * @param  array<string, mixed>  $identite  colonnes écrites par l'ancien code
 */
function entrepriseAComparer(array $identite = [], string $siren = InseePayload::SIREN): Company
{
    return Company::factory()->create(['siren' => $siren] + $identite + identiteDeLInsee());
}

/**
 * L'INSEE connaît les SIREN donnés, chacun avec son siège ; tout autre SIREN est introuvable.
 * Rend, dans l'ordre, les adresses demandées.
 *
 * @param  array<string, array{unite?: array<string, mixed>, periode?: array<string, mixed>, adresse?: array<string, mixed>}>  $connus
 * @return ArrayObject<int, string>
 */
function inseeConnaitPourComparer(array $connus = [InseePayload::SIREN => []]): ArrayObject
{
    $demandes = new ArrayObject;

    MockClient::global([
        LireUniteLegale::class => function (PendingRequest $attente) use ($connus, $demandes): MockResponse {
            $demandes[] = $attente->getRequest()->resolveEndpoint();
            $siren = substr($attente->getRequest()->resolveEndpoint(), strlen('/siren/'));

            if (! isset($connus[$siren])) {
                return MockResponse::make(InseePayload::erreur(404, 'introuvable'), 404);
            }

            return MockResponse::make(InseePayload::uniteLegale(['siren' => $siren] + ($connus[$siren]['unite'] ?? []), $connus[$siren]['periode'] ?? []));
        },
        LireEtablissement::class => function (PendingRequest $attente) use ($connus, $demandes): MockResponse {
            $demandes[] = $attente->getRequest()->resolveEndpoint();
            $siret = substr($attente->getRequest()->resolveEndpoint(), strlen('/siret/'));
            $corps = InseePayload::etablissement($connus[substr($siret, 0, 9)]['adresse'] ?? []);
            $corps['etablissement']['siren'] = substr($siret, 0, 9);
            $corps['etablissement']['siret'] = $siret;

            return MockResponse::make($corps);
        },
    ]);

    return $demandes;
}

function comparerLIdentite(): Rapport
{
    return app(Banc::class)->comparer(app(ComparaisonIdentite::class), 1000, 5);
}

test('une identité égale à celle de l\'INSEE ne compte aucun écart', function (): void {
    entrepriseAComparer();
    inseeConnaitPourComparer();

    $rapport = comparerLIdentite();

    expect($rapport->clesEnErreur())->toBe(0)
        ->and(array_keys($rapport->colonnes()))->toBe([...array_keys(identiteDeLInsee()), 'sirene_introuvable']);

    foreach ($rapport->colonnes() as $compte) {
        expect($compte)->toMatchArray(['identiques' => 1, 'differents' => 0, 'absents_ancien' => 0, 'absents_nouveau' => 0]);
    }
});

test('un écart se compte sous sa colonne, avec un exemple', function (): void {
    $entreprise = entrepriseAComparer(['name' => 'AUTRE NOM', 'city' => 'AIX-EN-PROVENCE']);
    entrepriseAComparer(['city' => 'AUBAGNE'], '732829320');
    inseeConnaitPourComparer([InseePayload::SIREN => [], '732829320' => []]);

    $colonnes = comparerLIdentite()->colonnes();

    expect($colonnes['name'])->toMatchArray(['identiques' => 1, 'differents' => 1])
        ->and($colonnes['name']['exemples'])->toBe([[$entreprise->id, 'AUTRE NOM', 'EPICERIE DU PORT']])
        ->and($colonnes['city'])->toMatchArray(['identiques' => 0, 'differents' => 2])
        ->and($colonnes['city']['exemples'])->toHaveCount(2)
        ->and($colonnes['legal_form'])->toMatchArray(['identiques' => 2, 'differents' => 0]);
});

test('chaque écart voulu par l\'ADR-013 se compte sous son étiquette (R21, R22, R23, R24, R25)', function (): void {
    $entreprise = entrepriseAComparer([
        'name' => 'N/A',
        'legal_form' => 'SARL',
        'status' => 'O',
        'creation_date' => '1900-01-01',
        'address' => '',
        'city' => null,
        'postal_code' => '[NON-DIFFUSIBLE]',
        'ape_label' => null,
    ]);
    inseeConnaitPourComparer();

    $colonnes = comparerLIdentite()->colonnes();
    $exemples = array_map(fn (array $compte): array => $compte['exemples'], $colonnes);

    expect($exemples)->toMatchArray([
        'name · R23 R1 nom vide ou N/A' => [[$entreprise->id, 'N/A', 'EPICERIE DU PORT']],
        'legal_form · R22 libellé au lieu du code' => [[$entreprise->id, 'SARL', '5710']],
        'status · R22 diffusion au lieu de l\'état' => [[$entreprise->id, 'O', 'active']],
        'creation_date · R25 date aberrante' => [[$entreprise->id, '1900-01-01', '2004-03-15']],
        'address · R21 vide' => [[$entreprise->id, '', '12 B RUE DES QUAIS']],
        'city · R21 vide' => [[$entreprise->id, null, 'MARSEILLE']],
        'postal_code · R24 valeur non diffusée' => [[$entreprise->id, '[NON-DIFFUSIBLE]', '13002']],
        'ape_label · libellé vide' => [[$entreprise->id, null, 'Commerce d\'alimentation générale']],
    ])
        ->and($colonnes)->not->toHaveKeys(['name', 'legal_form', 'status', 'creation_date', 'address', 'city', 'postal_code', 'ape_label'])
        ->and($colonnes['category'])->toMatchArray(['identiques' => 1, 'differents' => 0]);
});

test('un nom absent et une diffusion partielle écrite dans status portent aussi leur étiquette', function (): void {
    $entreprise = entrepriseAComparer(['name' => null, 'status' => 'P']);
    inseeConnaitPourComparer();

    $colonnes = comparerLIdentite()->colonnes();

    expect($colonnes['name · R23 R1 nom vide ou N/A']['exemples'])->toBe([[$entreprise->id, null, 'EPICERIE DU PORT']])
        ->and($colonnes['status · R22 diffusion au lieu de l\'état']['exemples'])->toBe([[$entreprise->id, 'P', 'active']]);
});

test('une date future et une valeur non diffusée, vides pour le nouveau code, gardent leur étiquette', function (): void {
    $entreprise = entrepriseAComparer(['name' => '[ND]', 'creation_date' => '2027-03-01']);
    entrepriseAComparer(['creation_date' => '1900-01-02'], '732829320');
    inseeConnaitPourComparer([
        InseePayload::SIREN => ['unite' => ['dateCreationUniteLegale' => '2027-03-01'], 'periode' => ['denominationUniteLegale' => '[ND]']],
        '732829320' => ['unite' => ['dateCreationUniteLegale' => '1900-01-02']],
    ]);

    $colonnes = comparerLIdentite()->colonnes();

    expect($colonnes['creation_date · R25 date aberrante']['exemples'])->toBe([[$entreprise->id, '2027-03-01', null]])
        ->and($colonnes['name · R24 valeur non diffusée']['exemples'])->toBe([[$entreprise->id, '[ND]', null]])
        ->and($colonnes['creation_date'])->toMatchArray(['identiques' => 1, 'differents' => 0]);
});

test('la comparaison n\'écrit aucune ligne', function (): void {
    $entreprise = entrepriseAComparer(['name' => 'AUTRE NOM', 'legal_form' => 'SARL', 'address' => '']);
    $avant = Company::query()->findOrFail($entreprise->id)->getAttributes();
    inseeConnaitPourComparer();

    $rapport = comparerLIdentite();

    expect($rapport->clesEnErreur())->toBe(0)
        ->and($rapport->colonnes()['name']['differents'])->toBe(1)
        ->and(Company::withTrashed()->count())->toBe(1)
        ->and(Company::query()->findOrFail($entreprise->id)->getAttributes())->toBe($avant);
});

test('un SIREN introuvable à l\'INSEE se compte à part, sans écart ni erreur', function (): void {
    $entreprise = entrepriseAComparer(['name' => 'AUTRE NOM']);
    inseeConnaitPourComparer([]);

    $rapport = comparerLIdentite();

    expect($rapport->clesEnErreur())->toBe(0)
        ->and($rapport->colonnes()['sirene_introuvable']['exemples'])->toBe([[$entreprise->id, '0', '1']])
        ->and($rapport->colonnes()['name'])->toMatchArray(['identiques' => 1, 'differents' => 0]);
});

test('l\'échantillon ne prend ni entreprise retirée ni SIREN mal formé, et s\'arrête à sa taille', function (): void {
    $retenue = entrepriseAComparer();
    $autre = entrepriseAComparer([], '732829320');
    entrepriseAComparer([], '443061841')->delete();
    entrepriseAComparer([], '123456789');
    entrepriseAComparer([], '000000000');
    entrepriseAComparer([], '');

    $comparaison = app(ComparaisonIdentite::class);

    expect($comparaison->cles(10))->toEqualCanonicalizing([$retenue->id, $autre->id])
        ->and($comparaison->cles(1))->toHaveCount(1);
});

test('un SIREN mal formé tiré ne réduit pas l\'échantillon : un nouveau tirage comble le manque', function (): void {
    $retenues = [entrepriseAComparer()->id, entrepriseAComparer([], '732829320')->id];
    entrepriseAComparer([], '123456789');
    entrepriseAComparer([], '000000000');
    entrepriseAComparer([], '12345');

    expect(app(ComparaisonIdentite::class)->cles(2))->toEqualCanonicalizing($retenues);
});

test('seule la préparation appelle l\'INSEE : le nouveau calcul tourne porte refusée', function (): void {
    entrepriseAComparer(['name' => 'AUTRE NOM']);
    $demandes = inseeConnaitPourComparer();

    $rapport = comparerLIdentite();

    expect($rapport->clesEnErreur())->toBe(0)
        ->and($rapport->colonnes()['name']['differents'])->toBe(1)
        ->and($demandes->getArrayCopy())->toBe(['/siren/'.InseePayload::SIREN, '/siret/'.InseePayload::SIREN.InseePayload::NIC_SIEGE]);
});

test('une ligne réécrite pendant l\'appel à l\'INSEE garde les étiquettes lues avant lui', function (): void {
    $entreprise = entrepriseAComparer(['legal_form' => 'SARL']);
    inseeConnaitPourComparer();
    $comparaison = app(ComparaisonIdentite::class);

    $ancien = $comparaison->ancien($entreprise->id);
    $prepare = $comparaison->preparer($entreprise->id);
    Company::query()->whereKey($entreprise->id)->update(['legal_form' => '5499']);

    expect(array_keys($comparaison->nouveau($entreprise->id, $prepare)))->toBe(array_keys($ancien))
        ->and($ancien)->toHaveKey('legal_form · R22 libellé au lieu du code');
});

test('le domaine identité est inscrit au banc', function (): void {
    entrepriseAComparer();
    inseeConnaitPourComparer();

    expect(Artisan::call('domaines:comparer', ['domaine' => 'identite', '--echantillon' => 1]))->toBe(0)
        ->and(Artisan::output())->toContain('sirene_introuvable')->toContain('Clés en erreur : 0');
});
