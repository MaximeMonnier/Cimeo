<?php

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Insee\LireEtablissement;
use App\Domaines\Commun\AppelsExternes\Insee\LireUniteLegale;
use App\Domaines\Identite\Ecriture\IdentiteEntreprise;
use App\Domaines\Identite\Portes\AjouterEntreprise;
use App\Domaines\Identite\Portes\EntrepriseDuSiren;
use App\Domaines\Identite\Portes\RegistreDuSiren;
use App\Domaines\Identite\Portes\RetirerEntreprise;
use App\Domaines\Identite\Regles\IdentiteSirene;
use App\Models\BodaccScan;
use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Saloon\Http\Request;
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
 * @param  array<string, mixed>  $unite
 * @param  array<string, mixed>  $periode
 * @param  array<string, mixed>  $adresse
 */
function inseeRepond(array $unite = [], array $periode = [], array $adresse = []): MockClient
{
    return MockClient::global([
        LireUniteLegale::class => MockResponse::make(InseePayload::uniteLegale($unite, $periode)),
        LireEtablissement::class => MockResponse::make(InseePayload::etablissement($adresse)),
    ]);
}

function entrepriseLue(string $siren = InseePayload::SIREN): ?Company
{
    return app(EntrepriseDuSiren::class)->obtenir($siren);
}

/**
 * Colonnes lues d'une réponse ; `$adresse` null : siège introuvable.
 *
 * @param  array<string, mixed>  $unite
 * @param  array<string, mixed>  $periode
 * @param  array<string, mixed>|null  $adresse
 * @return array<string, string|null>
 */
function colonnesLues(array $unite = [], array $periode = [], ?array $adresse = []): array
{
    $etablissement = $adresse === null ? null : InseePayload::etablissement($adresse)['etablissement'];

    return IdentiteSirene::colonnes(
        IdentiteSirene::depuisApi(InseePayload::uniteLegale($unite, $periode)['uniteLegale'], $etablissement),
    );
}

test('une société est créée avec son nom, l\'adresse de son siège, son activité, sa forme, sa catégorie, son état et son département', function (): void {
    $client = inseeRepond();

    $entreprise = entrepriseLue();

    expect($entreprise)->not->toBeNull()
        ->and($entreprise->only([
            'siren', 'name', 'address', 'postal_code', 'city', 'code_commune', 'departement', 'naf_code',
            'naf_nomenclature', 'ape_label', 'legal_form', 'category', 'status', 'fermee_le', 'diffusion', 'source',
        ]))->toBe([
            'siren' => InseePayload::SIREN,
            'name' => 'EPICERIE DU PORT',
            'address' => '12 B RUE DES QUAIS',
            'postal_code' => '13002',
            'city' => 'MARSEILLE',
            'code_commune' => '13202',
            'departement' => '13',
            'naf_code' => '47.11B',
            'naf_nomenclature' => 'NAFRev2',
            'ape_label' => 'Commerce d\'alimentation générale',
            'legal_form' => '5710',
            'category' => 'PME',
            'status' => 'active',
            'fermee_le' => null,
            'diffusion' => 'O',
            'source' => 'bodacc',
        ])
        ->and($entreprise->creation_date->toDateString())->toBe('2004-03-15')
        ->and($entreprise->trashed())->toBeFalse();

    $client->assertSentCount(2);
    $client->assertSent(fn (Request $requete): bool => $requete->resolveEndpoint() === '/siren/'.InseePayload::SIREN);
    $client->assertSent(fn (Request $requete): bool => $requete->resolveEndpoint() === '/siret/'.InseePayload::SIREN.InseePayload::NIC_SIEGE);
});

test('l\'appel porte la clé INSEE de la configuration', function (): void {
    $cles = [];
    MockClient::global([
        LireUniteLegale::class => function (PendingRequest $attente) use (&$cles): MockResponse {
            $cles[] = $attente->headers()->get('X-INSEE-Api-Key-Integration');

            return MockResponse::make(InseePayload::uniteLegale());
        },
        LireEtablissement::class => MockResponse::make(InseePayload::etablissement()),
    ]);

    entrepriseLue();

    expect($cles)->toBe(['cle-de-test']);
});

test('le complément d\'adresse vient en tête, suivi d\'une virgule', function (): void {
    expect(colonnesLues(adresse: ['complementAdresseEtablissement' => 'ZI DES PINS', 'indiceRepetitionEtablissement' => null])['address'])
        ->toBe('ZI DES PINS, 12 RUE DES QUAIS');
});

test('un entrepreneur individuel est nommé par son prénom usuel et son nom', function (array $periode, string $attendu): void {
    $colonnes = colonnesLues(['prenomUsuelUniteLegale' => 'MARIE'], $periode + ['denominationUniteLegale' => null, 'categorieJuridiqueUniteLegale' => '1000']);

    expect($colonnes['name'])->toBe($attendu)
        ->and($colonnes['legal_form'])->toBe('1000');
})->with([
    'nom de naissance' => [['nomUniteLegale' => 'DUPONT'], 'MARIE DUPONT'],
    'nom d\'usage avant celui de naissance' => [['nomUniteLegale' => 'DUPONT', 'nomUsageUniteLegale' => 'MARTIN'], 'MARIE MARTIN'],
]);

test('une valeur non diffusée est vide et la diffusion partielle est gardée', function (): void {
    inseeRepond(
        ['statutDiffusionUniteLegale' => 'P', 'prenomUsuelUniteLegale' => '[ND]'],
        ['denominationUniteLegale' => null, 'nomUniteLegale' => '[ND]', 'categorieJuridiqueUniteLegale' => '1000'],
        ['numeroVoieEtablissement' => '[ND]', 'indiceRepetitionEtablissement' => '[ND]', 'typeVoieEtablissement' => '[ND]', 'libelleVoieEtablissement' => '[NON-DIFFUSIBLE]'],
    );

    $entreprise = entrepriseLue();

    expect($entreprise->only(['name', 'address', 'postal_code', 'departement', 'diffusion']))->toBe([
        'name' => null,
        'address' => null,
        'postal_code' => '13002',
        'departement' => '13',
        'diffusion' => 'P',
    ]);
});

test('une date de création avant 1900-01-02 ou après le jour de l\'écriture est vide', function (string $date, ?string $attendu): void {
    expect(colonnesLues(['dateCreationUniteLegale' => $date])['creation_date'])->toBe($attendu);
})->with([
    'marqueur 1900-01-01' => ['1900-01-01', null],
    'premier jour admis' => ['1900-01-02', '1900-01-02'],
    'jour de l\'écriture' => ['2026-11-21', '2026-11-21'],
    'lendemain' => ['2026-11-22', null],
    'date impossible' => ['2025-02-30', null],
]);

test('le jour de l\'écriture se lit à l\'heure de Paris', function (): void {
    Date::setTestNow('2026-11-21 23:30:00');

    expect(colonnesLues(['dateCreationUniteLegale' => '2026-11-22'])['creation_date'])->toBe('2026-11-22');
});

test('une réponse pour un autre SIREN donne null, sans rien écrire', function (): void {
    MockClient::global([LireUniteLegale::class => MockResponse::make(InseePayload::uniteLegale(['siren' => '732829320']))]);

    expect(entrepriseLue())->toBeNull()
        ->and(Company::withTrashed()->count())->toBe(0);
});

test('un siège rendu pour un autre SIRET laisse créer l\'entreprise, sans adresse', function (): void {
    $siegeAutre = InseePayload::etablissement();
    $siegeAutre['etablissement']['siret'] = InseePayload::SIREN.'00020';
    MockClient::global([
        LireUniteLegale::class => MockResponse::make(InseePayload::uniteLegale()),
        LireEtablissement::class => MockResponse::make($siegeAutre),
    ]);

    expect(entrepriseLue()->only(['name', 'address']))->toBe(['name' => 'EPICERIE DU PORT', 'address' => null]);
});

test('une entreprise fermée est `closed`, datée du début de sa période fermée', function (): void {
    inseeRepond(periode: ['etatAdministratifUniteLegale' => 'C', 'dateDebut' => '2024-06-30']);

    $entreprise = entrepriseLue();

    expect($entreprise->status)->toBe('closed')
        ->and($entreprise->fermee_le->toDateString())->toBe('2024-06-30');
});

test('une activité d\'une autre nomenclature que NAFRev2 n\'a pas de libellé', function (): void {
    $colonnes = colonnesLues(periode: ['activitePrincipaleUniteLegale' => '52.1B', 'nomenclatureActivitePrincipaleUniteLegale' => 'NAFRev1']);

    expect($colonnes['naf_code'])->toBe('52.1B')
        ->and($colonnes['naf_nomenclature'])->toBe('NAFRev1')
        ->and($colonnes['ape_label'])->toBeNull();
});

test('un champ d\'adresse absent de la réponse garde la valeur stockée', function (): void {
    $entreprise = Company::factory()->create([
        'siren' => InseePayload::SIREN,
        'name' => 'NOM AVANT',
        'address' => '3 PLACE DU MARCHE',
        'postal_code' => '69001',
        'city' => 'LYON',
    ]);

    IdentiteEntreprise::mettreAJour($entreprise, colonnesLues(adresse: null), Date::now());

    expect($entreprise->fresh()->only(['name', 'address', 'postal_code', 'city']))->toBe([
        'name' => 'EPICERIE DU PORT',
        'address' => '3 PLACE DU MARCHE',
        'postal_code' => '69001',
        'city' => 'LYON',
    ]);
});

test('une adresse non diffusée dans la réponse efface la valeur stockée', function (): void {
    $entreprise = Company::factory()->create(['siren' => InseePayload::SIREN, 'address' => '3 PLACE DU MARCHE', 'postal_code' => '69001']);
    $nonDiffusee = array_fill_keys([
        'numeroVoieEtablissement', 'indiceRepetitionEtablissement', 'typeVoieEtablissement', 'libelleVoieEtablissement',
        'codePostalEtablissement', 'libelleCommuneEtablissement', 'codeCommuneEtablissement',
    ], '[ND]');

    IdentiteEntreprise::mettreAJour($entreprise, colonnesLues(adresse: $nonDiffusee), Date::now());

    expect($entreprise->fresh()->only(['address', 'postal_code', 'city', 'code_commune', 'departement']))->toBe([
        'address' => null,
        'postal_code' => null,
        'city' => null,
        'code_commune' => null,
        'departement' => null,
    ]);
});

test('une entreprise retirée est mise à jour et reste retirée', function (): void {
    $entreprise = Company::factory()->create(['siren' => InseePayload::SIREN, 'name' => 'NOM AVANT', 'source' => 'manual']);
    $entreprise->delete();

    IdentiteEntreprise::mettreAJour(Company::withTrashed()->findOrFail($entreprise->id), colonnesLues(), Date::now());

    $relue = Company::withTrashed()->findOrFail($entreprise->id);
    expect($relue->name)->toBe('EPICERIE DU PORT')
        ->and($relue->trashed())->toBeTrue()
        ->and($relue->source)->toBe('manual');
});

test('l\'identité écrite porte sa provenance', function (): void {
    inseeRepond();

    $entreprise = entrepriseLue();

    expect($entreprise->identite_source)->toBe('sirene')
        // Heure de l'écriture, après les deux appels que l'espacement de l'INSEE sépare.
        ->and($entreprise->identite_maj_le->toDateTimeString())->toBe(Date::now()->toDateTimeString());
});

test('une entreprise présente, retirée comprise, est rendue sans appel', function (bool $retiree): void {
    $client = MockClient::global([]);
    $presente = Company::factory()->create(['siren' => InseePayload::SIREN]);

    if ($retiree) {
        $presente->delete();
    }

    expect(entrepriseLue()?->id)->toBe($presente->id);
    $client->assertNothingSent();
})->with(['présente' => false, 'retirée' => true]);

test('l\'ajout restaure une entreprise retirée et la passe en `manual`', function (): void {
    $client = MockClient::global([]);
    $retiree = Company::factory()->create(['siren' => InseePayload::SIREN, 'source' => 'bodacc']);
    $retiree->delete();

    app(AjouterEntreprise::class)->ajouter(InseePayload::SIREN);

    $relue = Company::query()->findOrFail($retiree->id);
    expect($relue->source)->toBe('manual');
    $client->assertNothingSent();
});

test('l\'ajout passe en `manual` une entreprise présente', function (): void {
    $presente = Company::factory()->create(['siren' => InseePayload::SIREN, 'source' => 'bodacc', 'is_target' => true]);

    $ajoutee = app(AjouterEntreprise::class)->ajouter(InseePayload::SIREN);

    expect($ajoutee->id)->toBe($presente->id)
        ->and($presente->fresh()->source)->toBe('manual');
});

test('l\'ajout d\'un SIREN absent le crée en `manual`', function (): void {
    inseeRepond();
    $sourcesALaCreation = [];
    Company::created(function (Company $creee) use (&$sourcesALaCreation): void {
        $sourcesALaCreation[] = $creee->source;
    });

    $ajoutee = app(AjouterEntreprise::class)->ajouter(InseePayload::SIREN);

    expect($sourcesALaCreation)->toBe(['manual'])
        ->and($ajoutee->fresh()->only(['siren', 'name', 'source']))->toBe([
            'siren' => InseePayload::SIREN,
            'name' => 'EPICERIE DU PORT',
            'source' => 'manual',
        ]);
});

test('une entreprise créée par une autre requête pendant l\'appel est rendue, sans doublon', function (): void {
    $concurrente = null;
    MockClient::global([
        LireUniteLegale::class => function () use (&$concurrente): MockResponse {
            $concurrente = Company::factory()->create(['siren' => InseePayload::SIREN, 'name' => 'CREEE AILLEURS']);

            return MockResponse::make(InseePayload::uniteLegale());
        },
        LireEtablissement::class => MockResponse::make(InseePayload::etablissement()),
    ]);

    $entreprise = entrepriseLue();

    expect($entreprise->id)->toBe($concurrente->id)
        ->and(Company::withTrashed()->where('siren', InseePayload::SIREN)->count())->toBe(1);
});

test('une unité sans NIC de siège est créée sans adresse, sans lire le siège', function (): void {
    $client = MockClient::global([
        LireUniteLegale::class => MockResponse::make(InseePayload::uniteLegale(periode: ['nicSiegeUniteLegale' => null])),
    ]);

    $entreprise = entrepriseLue();

    expect($entreprise->only(['name', 'address', 'departement']))->toBe([
        'name' => 'EPICERIE DU PORT',
        'address' => null,
        'departement' => null,
    ]);
    $client->assertSentCount(1);
});

test('une unité introuvable ou non diffusible donne null, sans rien écrire', function (int $statut): void {
    MockClient::global([LireUniteLegale::class => MockResponse::make(InseePayload::erreur($statut, 'refus'), $statut)]);

    expect(entrepriseLue())->toBeNull()
        ->and(app(AjouterEntreprise::class)->ajouter(InseePayload::SIREN))->toBeNull()
        ->and(Company::withTrashed()->count())->toBe(0);
})->with(['introuvable' => 404, 'non diffusible' => 403]);

test('un SIREN à la clé de Luhn fausse donne null, sans appel', function (): void {
    $client = MockClient::global([]);

    expect(entrepriseLue('552100555'))->toBeNull()
        ->and(app(AjouterEntreprise::class)->ajouter('552100555'))->toBeNull()
        ->and(Company::withTrashed()->count())->toBe(0);
    $client->assertNothingSent();
});

test('un 429 puis un 500 lèvent EchecAppelExterne, sans rien écrire', function (): void {
    $client = MockClient::global([
        MockResponse::make(InseePayload::erreur(429, 'trop de requêtes'), 429),
        MockResponse::make(InseePayload::erreur(500, 'panne'), 500),
    ]);

    expect(fn () => entrepriseLue())->toThrow(function (EchecAppelExterne $echec): void {
        expect($echec->service)->toBe('insee')
            ->and($echec->statut)->toBe(500);
    });
    expect(Company::withTrashed()->count())->toBe(0);
    $client->assertSentCount(2);
});

test('un siège en panne lève EchecAppelExterne, sans rien écrire', function (): void {
    MockClient::global([
        LireUniteLegale::class => MockResponse::make(InseePayload::uniteLegale()),
        LireEtablissement::class => MockResponse::make(InseePayload::erreur(500, 'panne'), 500),
    ]);

    expect(fn () => entrepriseLue())->toThrow(EchecAppelExterne::class);
    expect(Company::withTrashed()->count())->toBe(0);
});

test('une réponse sans le champ attendu est un échec', function (string $requete, MockResponse $reponse): void {
    MockClient::global([
        LireUniteLegale::class => MockResponse::make(InseePayload::uniteLegale()),
        LireEtablissement::class => MockResponse::make(InseePayload::etablissement()),
        $requete => $reponse,
    ]);

    expect(fn () => entrepriseLue())->toThrow(function (EchecAppelExterne $echec): void {
        expect($echec->motif)->toBe('mal formée');
    });
    expect(Company::withTrashed()->count())->toBe(0);
})->with([
    'unité sans SIREN' => [LireUniteLegale::class, MockResponse::make(['header' => ['statut' => 200], 'uniteLegale' => ['statutDiffusionUniteLegale' => 'O']])],
    'siège sans SIRET' => [LireEtablissement::class, MockResponse::make(['header' => ['statut' => 200], 'etablissement' => ['siren' => InseePayload::SIREN]])],
]);

test('un siège introuvable ou non diffusible laisse créer l\'entreprise, sans adresse', function (int $statut): void {
    MockClient::global([
        LireUniteLegale::class => MockResponse::make(InseePayload::uniteLegale()),
        LireEtablissement::class => MockResponse::make(InseePayload::erreur($statut, 'refus'), $statut),
    ]);

    $entreprise = entrepriseLue();

    expect($entreprise->only(['name', 'address', 'postal_code', 'city', 'code_commune', 'departement']))->toBe([
        'name' => 'EPICERIE DU PORT',
        'address' => null,
        'postal_code' => null,
        'city' => null,
        'code_commune' => null,
        'departement' => null,
    ]);
})->with(['introuvable' => 404, 'non diffusible' => 403]);

test('le retrait du suivi repasse une cible en `bodacc`, sans la retirer', function (): void {
    $cible = Company::factory()->create(['siren' => InseePayload::SIREN, 'source' => 'manual', 'is_target' => true]);

    app(RetirerEntreprise::class)->retirer($cible);

    $cible->refresh();
    expect($cible->source)->toBe('bodacc')
        ->and($cible->trashed())->toBeFalse();
});

test('le retrait du suivi retire une entreprise `manual` qui n\'est pas cible', function (): void {
    $suivie = Company::factory()->create(['siren' => InseePayload::SIREN, 'source' => 'manual', 'is_target' => false]);

    app(RetirerEntreprise::class)->retirer($suivie);

    expect($suivie->refresh()->trashed())->toBeTrue()
        ->and($suivie->source)->toBe('manual');
});

test('le retrait du suivi laisse une entreprise qui n\'est pas `manual`', function (): void {
    $nonSuivie = Company::factory()->create(['siren' => InseePayload::SIREN, 'source' => 'bodacc', 'is_target' => false]);

    app(RetirerEntreprise::class)->retirer($nonSuivie);

    expect($nonSuivie->refresh()->trashed())->toBeFalse()
        ->and($nonSuivie->source)->toBe('bodacc');
});

test('l\'enrichissement du registre écrit l\'identité SIRENE sur chaque ligne du SIREN, datée de l\'appel', function (): void {
    inseeRepond();
    $lignes = BodaccScan::factory()->count(2)->create([
        'siren' => InseePayload::SIREN,
        'code_naf' => null,
        'forme_juridique' => null,
        'enriched_at' => null,
    ]);
    $autre = BodaccScan::factory()->create(['siren' => '732829320', 'code_naf' => null, 'enriched_at' => null]);

    expect(app(RegistreDuSiren::class)->enrichir(InseePayload::SIREN))->toBeTrue();

    foreach ($lignes as $ligne) {
        $ligne->refresh();
        expect($ligne->code_naf)->toBe('47.11B')
            ->and($ligne->forme_juridique)->toBe('5710')
            ->and($ligne->tranche_effectif)->toBe('11')
            ->and($ligne->enriched_at->toDateTimeString())->toBe(Date::now()->toDateTimeString());
    }

    expect($autre->refresh()->code_naf)->toBeNull()
        ->and($autre->enriched_at)->toBeNull();
});

test('l\'enrichissement du registre d\'un SIREN introuvable rend false, sans rien écrire', function (): void {
    MockClient::global([LireUniteLegale::class => MockResponse::make(InseePayload::erreur(404, 'Introuvable'), 404)]);
    $ligne = BodaccScan::factory()->create(['siren' => InseePayload::SIREN, 'code_naf' => null, 'enriched_at' => null]);

    expect(app(RegistreDuSiren::class)->enrichir(InseePayload::SIREN))->toBeFalse()
        ->and($ligne->refresh()->code_naf)->toBeNull()
        ->and($ligne->enriched_at)->toBeNull();
});
