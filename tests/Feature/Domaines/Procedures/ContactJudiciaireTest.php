<?php

use App\Models\BodaccAnnouncement;
use App\Models\Company;
use App\Models\ContactJudiciaire;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Date::setTestNow('2026-11-08 10:00:00');
});

/**
 * @param  array<string, mixed>  $colonnes
 */
function jugementAvecContact(Company $entreprise, ?string $complement, array $colonnes = []): BodaccAnnouncement
{
    return BodaccAnnouncement::factory()->collective()->pourEntreprise($entreprise)->create($colonnes + [
        'date' => '2025-03-20',
        'nature_jugement' => "Jugement d'ouverture d'une procédure de redressement judiciaire",
        'complement_jugement' => $complement,
    ]);
}

function extraireLesContacts(): void
{
    expect(Artisan::call('procedures:qualifier-entreprises'))->toBe(0);
}

test('administrateur et mandataire sont extraits, avec leur annonce et la date du jugement', function (): void {
    $entreprise = Company::factory()->create();
    $annonce = jugementAvecContact(
        $entreprise,
        "Ouvre la procédure de redressement - Date de cessation des paiements : 30 Septembre 2026 - Administrateur : SAS ETUDE ESSAI, En la personne de Maître Jeanne EXEMPLE 1 Rue de l'Essai, 67000 STRASBOURG - Mandataire judiciaire : SELARL MANDATAIRES ESSAI, En la personne de Maître Paul TEST 2 Rue de l'Exemple, 67000 STRASBOURG - Les déclarations des créances sont à adresser au mandataire",
        ['date_jugement' => '2025-03-10'],
    );

    extraireLesContacts();

    $contacts = ContactJudiciaire::query()->orderBy('id')->get();

    expect($contacts->pluck('role')->all())->toBe(['administrateur', 'mandataire'])
        ->and($contacts->pluck('nom')->all())->toBe(['SAS ETUDE ESSAI', 'SELARL MANDATAIRES ESSAI'])
        ->and($contacts[0]->designation)->toBe("SAS ETUDE ESSAI, En la personne de Maître Jeanne EXEMPLE 1 Rue de l'Essai, 67000 STRASBOURG")
        ->and($contacts[1]->designation)->toBe("SELARL MANDATAIRES ESSAI, En la personne de Maître Paul TEST 2 Rue de l'Exemple, 67000 STRASBOURG")
        ->and($contacts[0]->company_id)->toBe($entreprise->id)
        ->and($contacts[0]->bodacc_announcement_id)->toBe($annonce->id)
        ->and($contacts[0]->date->toDateString())->toBe('2025-03-10');
});

test('le liquidateur est extrait, sans égard à la casse du rôle ni au tiret qui le précède', function (): void {
    $entreprise = Company::factory()->create();
    jugementAvecContact($entreprise, 'Prononce la liquidation judiciaire - - LIQUIDATEUR judiciaire : SELARL LIQUIDATION ESSAI, 3 Rue du Test, 67000 STRASBOURG');

    extraireLesContacts();

    $contact = $entreprise->contactsJudiciaires()->sole();

    expect($contact->role)->toBe('liquidateur')
        ->and($contact->nom)->toBe('SELARL LIQUIDATION ESSAI');
});

test('le commissaire à l\'exécution du plan est extrait, quelle que soit l\'apostrophe', function (): void {
    $entreprise = Company::factory()->create();
    jugementAvecContact($entreprise, "Arrête un plan de redressement - Commissaire à l'exécution du plan : SELARL PLAN ESSAI, 4 Rue du Test", ['date' => '2025-04-20']);
    jugementAvecContact($entreprise, 'Arrête un plan de redressement - Commissaire à l’exécution du plan : SELARL AUTRE ESSAI, 5 Rue du Test', ['date' => '2025-05-20']);

    extraireLesContacts();

    expect($entreprise->contactsJudiciaires()->pluck('role')->all())->toBe(['commissaire_plan', 'commissaire_plan'])
        ->and($entreprise->contactsJudiciaires()->pluck('nom')->all())->toBe(['SELARL AUTRE ESSAI', 'SELARL PLAN ESSAI']);
});

test('le nom s\'arrête avant « En la personne de », et nom et désignation sont coupés à leur longueur', function (): void {
    $entreprise = Company::factory()->create();
    jugementAvecContact($entreprise, 'Liquidateur : SELARL SANS VIRGULE En la personne de Maître Paul TEST, 1 Rue de l\'Essai', ['date' => '2025-04-20']);
    jugementAvecContact($entreprise, 'Liquidateur : '.str_repeat('A', 1200), ['date' => '2025-05-20']);
    jugementAvecContact($entreprise, 'Mandataire : SELARL PRISE prise en la personne de Maître Paul TEST 1 Rue de l\'Essai', ['date' => '2025-06-20']);
    jugementAvecContact($entreprise, 'Administrateur : SELARL REPRESENTEE représentée par Maître Paul TEST 1 Rue de l\'Essai', ['date' => '2025-07-20']);

    extraireLesContacts();

    $contacts = $entreprise->contactsJudiciaires()->get();

    expect($contacts[3]->nom)->toBe('SELARL SANS VIRGULE')
        ->and(mb_strlen($contacts[2]->nom))->toBe(255)
        ->and(mb_strlen($contacts[2]->designation))->toBe(1000)
        ->and($contacts[1]->nom)->toBe('SELARL PRISE')
        ->and($contacts[0]->nom)->toBe('SELARL REPRESENTEE');
});

test('chaque intitulé relevé, au singulier comme au pluriel, donne son rôle', function (string $intitule, string $role): void {
    $entreprise = Company::factory()->create();
    jugementAvecContact($entreprise, "Ouvre la procédure - {$intitule} : SELARL INTITULE ESSAI, 1 Rue du Test");

    extraireLesContacts();

    $contact = $entreprise->contactsJudiciaires()->sole();

    expect($contact->role)->toBe($role)
        ->and($contact->nom)->toBe('SELARL INTITULE ESSAI');
})->with([
    'mandataire à la liquidation' => ['Mandataire judiciaire à la liquidation des entreprises', 'liquidateur'],
    'mandataire liquidateur' => ['Mandataire liquidateur', 'liquidateur'],
    'représentant des créanciers' => ['Représentant des créanciers', 'mandataire'],
    'administrateur avec mission' => ["Administrateur judiciaire avec mission d'assistance", 'administrateur'],
    'administrateurs' => ['Administrateurs', 'administrateur'],
    'administrateurs judiciaires' => ['Administrateurs judiciaires', 'administrateur'],
    'mandataires' => ['Mandataires', 'mandataire'],
    'mandataires judiciaires' => ['Mandataires judiciaires', 'mandataire'],
    'liquidateurs' => ['Liquidateurs', 'liquidateur'],
    'liquidateurs judiciaires' => ['Liquidateurs judiciaires', 'liquidateur'],
    'commissaires à l\'exécution du plan' => ["Commissaires à l'exécution du plan", 'commissaire_plan'],
]);

test('un second rôle annoncé après « . » ou « , » donne son contact, et la désignation du premier s\'arrête avant lui', function (string $separateur, string $intitule, string $role): void {
    $entreprise = Company::factory()->create();
    jugementAvecContact($entreprise, "Ouvre la procédure - Administrateur : SAS ETUDE ESSAI, En la personne de Maître Jeanne EXEMPLE 1 Rue de l'Essai, 67000 STRASBOURG{$separateur}{$intitule} : SELARL SECOND ESSAI, 2 Rue de l'Exemple, 67000 STRASBOURG");

    extraireLesContacts();

    $contacts = ContactJudiciaire::query()->orderBy('id')->get();

    expect($contacts->pluck('role')->all())->toBe(['administrateur', $role])
        ->and($contacts[0]->designation)->toBe("SAS ETUDE ESSAI, En la personne de Maître Jeanne EXEMPLE 1 Rue de l'Essai, 67000 STRASBOURG")
        ->and($contacts[1]->nom)->toBe('SELARL SECOND ESSAI');
})->with([
    'point' => ['. ', 'Mandataire judiciaire', 'mandataire'],
    'virgule, apostrophe courbe' => [', ', 'Commissaires à l’exécution du plan', 'commissaire_plan'],
]);

test('une virgule qui ne précède pas un intitulé suivi de « : » ne découpe pas le complément', function (): void {
    $entreprise = Company::factory()->create();
    jugementAvecContact($entreprise, 'Liquidateur : SELARL ADRESSE ESSAI, 3 Rue du Test, 67000 STRASBOURG, mandataire de la société');

    extraireLesContacts();

    $contact = $entreprise->contactsJudiciaires()->sole();

    expect($contact->designation)->toBe('SELARL ADRESSE ESSAI, 3 Rue du Test, 67000 STRASBOURG, mandataire de la société');
});

test('un complément sans contact ne donne aucune ligne', function (): void {
    $entreprise = Company::factory()->create();
    jugementAvecContact($entreprise, "Ouvre la procédure de sauvegarde - Date de cessation des paiements : 12 Août 2026 - Mission de l'administrateur judiciaire : assistance");
    jugementAvecContact($entreprise, null);
    jugementAvecContact($entreprise, 'Liquidateur : SELARL AUTRE FAMILLE, 1 Rue du Test', ['famille_avis' => 'modification']);

    extraireLesContacts();

    expect(ContactJudiciaire::query()->count())->toBe(0);
});

test('une annonce sans aucune date ne donne aucun contact, et la qualification écrit le reste', function (): void {
    $entreprise = Company::factory()->create();
    jugementAvecContact($entreprise, 'Liquidateur : SELARL SANS DATE, 1 Rue du Test', ['date' => null, 'date_jugement' => null]);
    jugementAvecContact($entreprise, 'Liquidateur : SELARL DATEE, 1 Rue du Test');

    extraireLesContacts();

    expect($entreprise->contactsJudiciaires()->pluck('nom')->all())->toBe(['SELARL DATEE']);
});

test('le contact en cours est celui de la dernière annonce, dans l\'ordre de l\'état de procédure', function (): void {
    $entreprise = Company::factory()->create();
    jugementAvecContact($entreprise, 'Liquidateur : SELARL DERNIERE, 1 Rue du Test', ['date' => '2025-01-10', 'date_jugement' => '2025-01-05']);
    jugementAvecContact($entreprise, 'Liquidateur : SELARL PRECEDENTE, 1 Rue du Test', ['date' => '2025-01-08', 'date_jugement' => null]);

    extraireLesContacts();

    expect($entreprise->contactsJudiciaires()->pluck('nom')->all())->toBe(['SELARL DERNIERE', 'SELARL PRECEDENTE']);
});

test('les contacts de l\'entreprise sont remplacés au recalcul (#198), ceux des autres gardés', function (): void {
    $entreprise = Company::factory()->create();
    $voisine = Company::factory()->create();
    $annonce = jugementAvecContact($entreprise, 'Liquidateur : SELARL ANCIENNE, 1 Rue du Test');
    jugementAvecContact($voisine, 'Liquidateur : SELARL VOISINE, 1 Rue du Test');

    extraireLesContacts();

    Date::setTestNow('2026-11-09 10:00:00');
    $annonce->update(['complement_jugement' => 'Liquidateur : SELARL NOUVELLE, 1 Rue du Test']);

    extraireLesContacts();

    expect($entreprise->contactsJudiciaires()->pluck('nom')->all())->toBe(['SELARL NOUVELLE'])
        ->and($voisine->contactsJudiciaires()->pluck('nom')->all())->toBe(['SELARL VOISINE']);
});
