<?php

use App\Domaines\Commun\AppelsExternes\Bodacc\LireAnnoncesDuJour;
use App\Domaines\Procedures\Ecriture\AnnoncesRegistre;
use App\Models\BodaccScan;
use App\Models\TacheAvancement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Tests\Support\BodaccPayload;

uses(RefreshDatabase::class);

const LECTURE_REGISTRE = 'procedures:lire-annonces-bodacc';

beforeEach(function (): void {
    Date::setTestNow('2026-11-08 10:00:00');
    Sleep::fake(syncWithCarbon: true);
    TacheAvancement::query()->create(['tache' => LECTURE_REGISTRE, 'position' => '2026-11-06']);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/**
 * Le BODACC ne répond que pour une famille, les autres sont vides.
 *
 * @param  Closure(array<string, mixed>): MockResponse  $reponse
 */
function registreSimule(string $famille, Closure $reponse): void
{
    MockClient::global([
        LireAnnoncesDuJour::class => function (PendingRequest $attente) use ($famille, $reponse): MockResponse {
            $parametres = $attente->query()->all();

            return $parametres['refine.familleavis'] === $famille
                ? $reponse($parametres)
                : MockResponse::make(['nhits' => 0, 'records' => []]);
        },
    ]);
}

/**
 * @param  list<array<string, mixed>>  $enregistrements
 * @param  array<string, mixed>  $parametres
 */
function pageRegistre(array $enregistrements, array $parametres): MockResponse
{
    return MockResponse::make([
        'nhits' => count($enregistrements),
        'records' => array_slice($enregistrements, $parametres['start'], $parametres['rows']),
    ]);
}

function ligneRegistre(string $annonceId): BodaccScan
{
    return BodaccScan::query()->where('annonce_id', $annonceId)->sole();
}

test('une modification lue est écrite au registre avec ses colonnes BODACC', function (): void {
    registreSimule('modification', fn (array $parametres): MockResponse => pageRegistre([BodaccPayload::modification()], $parametres));

    expect(Artisan::call(LECTURE_REGISTRE))->toBe(0);

    $ligne = ligneRegistre('B202500226');

    expect($ligne->siren)->toBe('518018734')
        ->and($ligne->type_annonce)->toBe('modification')
        ->and($ligne->sous_type)->toBe('annonce')
        ->and($ligne->date_publication->toDateString())->toBe('2025-01-31')
        ->and($ligne->tribunal)->toBe('Greffe du Tribunal de Commerce de Bourg-en-Bresse')
        ->and($ligne->adresse_siege)->toBe('01330 Villars-les-Dombes')
        ->and($ligne->code_postal)->toBe('01330')
        ->and($ligne->prix_cession)->toBeNull()
        ->and($ligne->cession_type)->toBe('unknown');
});

test('une radiation lue est écrite au registre', function (): void {
    registreSimule('radiation', fn (array $parametres): MockResponse => pageRegistre([BodaccPayload::radiation()], $parametres));

    expect(Artisan::call(LECTURE_REGISTRE))->toBe(0);

    $ligne = ligneRegistre('B202500222');

    expect($ligne->siren)->toBe('983260696')
        ->and($ligne->type_annonce)->toBe('radiation');
});

test('une vente lue est écrite avec son prix, son acquéreur et sa catégorie', function (): void {
    registreSimule('vente', fn (array $parametres): MockResponse => pageRegistre([BodaccPayload::cession()], $parametres));

    expect(Artisan::call(LECTURE_REGISTRE))->toBe(0);

    $ligne = ligneRegistre('A20250251206');

    expect($ligne->siren)->toBe('442896270')
        ->and($ligne->type_annonce)->toBe('cession_fonds')
        ->and($ligne->prix_cession)->toBe(80000)
        ->and($ligne->siren_acheteur)->toBe('442896270')
        ->and($ligne->nom_acheteur)->toBe('PAQUEBOT')
        ->and($ligne->categorie_vente)->toBe("Achat d'un fonds par une personne morale (insertion provisoire)");
});

test('l\'année de scan et la source suivent la parution', function (): void {
    AnnoncesRegistre::ecrire(BodaccPayload::champsModification(['dateparution' => '2023-03-14']));

    $ligne = ligneRegistre('B202500226');

    expect($ligne->scan_year)->toBe(2023)
        ->and($ligne->source)->toBe('bodacc_2023');
});

test('annonce_id et numero_annonce portent id et numeroannonce, pas la lettre du bulletin', function (): void {
    AnnoncesRegistre::ecrire(BodaccPayload::champsModification(['id' => 'B20250099', 'numeroannonce' => 99]));

    expect(ligneRegistre('B20250099')->numero_annonce)->toBe('99');
});

test('les colonnes SIRENE et INPI d\'une ligne existante sont gardées', function (): void {
    $existante = BodaccScan::factory()->create([
        'annonce_id' => 'B202500226',
        'siren' => '518018734',
        'type_annonce' => 'modification',
        'date_publication' => '2025-01-31',
        'scan_year' => 2025,
        'code_naf' => '47.11Z',
        'tranche_effectif' => '11',
        'forme_juridique' => 'SAS',
        'date_creation_entreprise' => '2010-05-01',
        'sirene_raw' => ['etat' => 'A'],
        'enriched_at' => '2026-01-01 00:00:00',
        'nom_dirigeant' => 'DUPONT Jean',
        'cession_type' => 'amiable',
    ]);

    expect(AnnoncesRegistre::ecrire(BodaccPayload::champsModification()))->toBe('ecrite');

    $ligne = $existante->refresh();

    expect(BodaccScan::query()->count())->toBe(1)
        ->and($ligne->code_naf)->toBe('47.11Z')
        ->and($ligne->tranche_effectif)->toBe('11')
        ->and($ligne->forme_juridique)->toBe('SAS')
        ->and($ligne->date_creation_entreprise->toDateString())->toBe('2010-05-01')
        ->and($ligne->sirene_raw)->toBe(['etat' => 'A'])
        ->and($ligne->enriched_at)->not->toBeNull()
        ->and($ligne->nom_dirigeant)->toBe('DUPONT Jean')
        ->and($ligne->cession_type)->toBe('amiable');
});

test('le nom d\'une ligne existante est gardé quand l\'annonce n\'en porte pas', function (): void {
    $existante = BodaccScan::factory()->create([
        'annonce_id' => 'B202500226',
        'siren' => '518018734',
        'type_annonce' => 'modification',
        'date_publication' => '2025-01-31',
        'scan_year' => 2025,
        'raison_sociale' => 'NOM DEJA CONNU',
    ]);

    AnnoncesRegistre::ecrire(Arr::except(BodaccPayload::champsModification(), 'commercant'));

    expect($existante->refresh()->raison_sociale)->toBe('NOM DEJA CONNU');
});

test('le nom vient de la première personne de listepersonnes, sinon de commercant', function (): void {
    $cas = [
        'denomination' => [['personne' => ['denomination' => 'ACME', 'nom' => 'IGNORE']], 'ACME'],
        'nom et prénom' => [['personne' => ['nom' => 'GASQUEZ', 'prenom' => 'Priscillia']], 'GASQUEZ Priscillia'],
        'nom d\'usage faute de nom' => [['personne' => ['nomUsage' => 'MAUREY', 'prenom' => 'Marine']], 'MAUREY Marine'],
        'première de plusieurs' => [['personne' => [['denomination' => 'PREMIERE'], ['denomination' => 'SECONDE']]], 'PREMIERE'],
        'sans personne' => [null, 'GASQUEZ ALONSO, Priscillia'],
    ];

    foreach ($cas as $libelle => [$personnes, $attendu]) {
        $champs = BodaccPayload::champsModification(['id' => substr(md5($libelle), 0, 10)]);

        if ($personnes !== null) {
            $champs['listepersonnes'] = json_encode($personnes, JSON_UNESCAPED_UNICODE);
        }

        BodaccScan::query()->delete();
        AnnoncesRegistre::ecrire($champs);

        expect(ligneRegistre($champs['id'])->raison_sociale)->toBe($attendu, $libelle);
    }

    AnnoncesRegistre::ecrire(BodaccPayload::champsModification([
        'id' => 'LONG',
        'dateparution' => '2025-02-01',
        'listepersonnes' => json_encode(['personne' => ['denomination' => str_repeat('é', 300)]]),
    ]));

    expect(mb_strlen(ligneRegistre('LONG')->raison_sociale))->toBe(255);
});

test('bodacc_raw ne garde que les clés lues', function (): void {
    AnnoncesRegistre::ecrire(BodaccPayload::champsCession());

    $brut = ligneRegistre('A20250251206')->bodacc_raw;

    expect(array_keys($brut))->toBe(['fields'])
        ->and(array_keys($brut['fields']))->toEqualCanonicalizing([
            'id',
            'acte',
            'registre',
            'typeavis',
            'commercant',
            'typeavis_lib',
            'numeroannonce',
            'listepersonnes',
            'familleavis_lib',
            'listeetablissements',
        ]);
});

test('une ligne de l\'ancien scan sans annonce_id est retrouvée par l\'unique actuel, pas doublée', function (): void {
    $ancienne = BodaccScan::factory()->create([
        'annonce_id' => null,
        'siren' => '518018734',
        'type_annonce' => 'modification',
        'date_publication' => '2025-01-31',
        'scan_year' => 2025,
        'numero_annonce' => 'B',
    ]);

    AnnoncesRegistre::ecrire(BodaccPayload::champsModification());

    $ancienne->refresh();

    expect(BodaccScan::query()->count())->toBe(1)
        ->and($ancienne->annonce_id)->toBe('B202500226')
        ->and($ancienne->numero_annonce)->toBe('6');
});

test('un jour de modifications au-dessus de 10000 annonces est relu par département', function (): void {
    $sansRegistre = fn (string $prefixe): array => array_map(
        fn (int $rang): array => ['recordid' => "{$prefixe}-{$rang}", 'fields' => ['id' => "{$prefixe}{$rang}", 'familleavis' => 'modification']],
        range(1, 5000),
    );
    $parDepartement = ['75' => [...$sansRegistre('paris'), BodaccPayload::modification()], '2A' => $sansRegistre('corse')];

    registreSimule('modification', function (array $parametres) use ($parDepartement): MockResponse {
        if (isset($parametres['refine.numerodepartement'])) {
            return pageRegistre($parDepartement[$parametres['refine.numerodepartement']], $parametres);
        }

        if (($parametres['facet'] ?? null) === 'numerodepartement') {
            return MockResponse::make(['nhits' => 10001, 'records' => [], 'facet_groups' => [
                ['name' => 'numerodepartement', 'facets' => [['name' => '75', 'count' => 5001], ['name' => '2A', 'count' => 5000]]],
            ]]);
        }

        return MockResponse::make(['nhits' => 10001, 'records' => []]);
    });

    expect(Artisan::call(LECTURE_REGISTRE))->toBe(0)
        ->and(Artisan::output())->toContain('annonces sans SIREN : 10000')
        ->and(BodaccScan::query()->pluck('annonce_id')->all())->toBe(['B202500226'])
        ->and(TacheAvancement::query()->where('tache', LECTURE_REGISTRE)->value('position'))->toBe('2026-11-07');
});
