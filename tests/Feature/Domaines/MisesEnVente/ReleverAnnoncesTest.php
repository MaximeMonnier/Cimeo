<?php

use App\Domaines\MisesEnVente\Regles\SourcesAnnonces;
use App\Models\Listing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

/**
 * `annonces:relever` : le flux de Transentreprise se lit par la porte, ses offres s'écrivent dans
 * `listings`, anonymes, motif lu dans l'offre seule, département sous les clés des cartes (ADR-017).
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    Date::setTestNow('2026-12-08 07:00:00');
    Sleep::fake(syncWithCarbon: true);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

function offreTransentreprise(string $id, string $titre, string $chemin, string $description = '', string $publie = 'Mon, 07 Dec 2026 09:30:00 +0100'): string
{
    $lien = "https://www.transentreprise.com/offres/fiche/{$id}/{$chemin}";

    return "<item><title>{$titre}</title><link>{$lien}</link><guid>{$lien}</guid><description><![CDATA[{$description}]]></description><pubDate>{$publie}</pubDate></item>";
}

/**
 * @param  list<string>|int  $offres  les offres du flux, ou le statut d'une panne
 */
function fluxTransentrepriseRepond(array|int $offres): void
{
    MockClient::destroyGlobal();
    MockClient::global([
        SourcesAnnonces::SOURCES[SourcesAnnonces::TRANSENTREPRISE] => is_int($offres)
            ? MockResponse::make('panne', $offres, ['Content-Type' => 'text/html'])
            : MockResponse::make(
                '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>Offres</title>'.implode('', $offres).'</channel></rss>',
                200,
                ['Content-Type' => 'application/rss+xml; charset=UTF-8'],
            ),
    ]);
}

test('une offre nouvelle s\'écrit active, anonyme, avec ses champs lus dans l\'offre', function (): void {
    fluxTransentrepriseRepond([offreTransentreprise(
        'PAC264802A',
        'MENUISERIE / AGENCEMENT - ALPES DE HAUTE PROVENCE',
        'menuiserie-agencement/provence-alpes-cote-dazur/alpes-de-haute-provence/verdon',
        '<p>Entreprise basée à Saint-Étienne-les-Orgues, CA 2025 : 260 000 €. Prix de cession : 90 000 €. Départ à la retraite du dirigeant.</p>',
    )]);

    $this->artisan('annonces:relever')->assertSuccessful();

    $annonce = Listing::query()->sole();
    expect($annonce->only(['source', 'external_id', 'secteur_raw', 'commune', 'departement', 'region', 'ca_min', 'prix_demande', 'motif_cession', 'siren', 'is_active']))->toBe([
        'source' => 'transentreprise',
        'external_id' => 'PAC264802A',
        'secteur_raw' => 'MENUISERIE / AGENCEMENT',
        'commune' => 'Saint-Étienne-les-Orgues',
        'departement' => '04',
        'region' => 'Provence Alpes Cote Dazur',
        'ca_min' => 260000,
        'prix_demande' => 90000,
        'motif_cession' => 'retraite',
        'siren' => null,
        'is_active' => true,
    ])->and($annonce->getRawOriginal('date_publication'))->toBe('2026-12-07');
});

test('le département d\'une offre corse ou d\'outre-mer s\'écrit sous les clés des cartes', function (string $chemin, ?string $attendu): void {
    fluxTransentrepriseRepond([offreTransentreprise('COR1', 'HOTEL', $chemin)]);

    $this->artisan('annonces:relever')->assertSuccessful();

    expect(Listing::query()->sole()->departement)->toBe($attendu);
})->with([
    'Corse-du-Sud' => ['hotel/corse/corse-du-sud/ajaccio', '20'],
    'Haute-Corse' => ['hotel/corse/haute-corse', '20'],
    'Val-d\'Oise' => ['hotel/ile-de-france/val-doise', '95'],
    'La Réunion' => ['hotel/outre-mer/la-reunion', '974'],
    'région seule' => ['hotel/bretagne', null],
]);

test('le motif ne se lit que dans le texte de l\'offre, jamais dans son titre ni son adresse', function (): void {
    fluxTransentrepriseRepond([offreTransentreprise('BRT1', 'DEPART DE LA BOULANGERIE', 'depart-retraite/bretagne', 'Belle affaire, clientèle fidèle.')]);

    $this->artisan('annonces:relever')->assertSuccessful();

    expect(Listing::query()->sole()->motif_cession)->toBeNull();
});

test('le motif se lit en mots entiers : « département » n\'est pas un départ', function (string $texte, ?string $attendu): void {
    fluxTransentrepriseRepond([offreTransentreprise('OCC1', 'GARAGE', 'garage/occitanie/tarn', $texte)]);

    $this->artisan('annonces:relever')->assertSuccessful();

    expect(Listing::query()->sole()->motif_cession)->toBe($attendu);
})->with([
    'département' => ['Garage reconnu dans le département du Tarn.', null],
    'départements limitrophes' => ['Clientèle des départements limitrophes.', null],
    'départ du dirigeant' => ['Cession pour départ du dirigeant.', 'départ'],
    'raisons de santé' => ['Vente pour raisons de santé.', 'raisons de santé'],
]);

test('une offre déjà connue se remet à jour et se réactive, sans nouvelle ligne', function (): void {
    Listing::query()->create(['source' => 'transentreprise', 'external_id' => 'HDF1', 'url' => 'https://www.transentreprise.com/offres/fiche/HDF1/ancien', 'titre' => 'ANCIEN', 'is_active' => false, 'scraped_at' => '2026-11-01 06:00:00']);
    fluxTransentrepriseRepond([offreTransentreprise('HDF1', 'BOUCHERIE', 'boucherie/hauts-de-france/nord')]);

    $this->artisan('annonces:relever')->expectsOutputToContain('annonces déjà connues, mises à jour : 1')->assertSuccessful();

    $annonce = Listing::query()->sole();
    expect($annonce->titre)->toBe('BOUCHERIE')
        ->and($annonce->is_active)->toBeTrue()
        ->and($annonce->departement)->toBe('59')
        ->and($annonce->getRawOriginal('scraped_at'))->toBe('2026-11-01 06:00:00');
});

test('un flux en panne est un échec compté, rien ne s\'écrit', function (): void {
    fluxTransentrepriseRepond(503);

    $this->artisan('annonces:relever')->assertFailed();

    expect(Listing::query()->count())->toBe(0);
});

test('seul Transentreprise est relevé', function (): void {
    expect(array_keys(SourcesAnnonces::SOURCES))->toBe(['transentreprise'])
        ->and(SourcesAnnonces::estRelevee('jal'))->toBeFalse()
        ->and(SourcesAnnonces::estRelevee('greffe'))->toBeFalse()
        ->and(SourcesAnnonces::OFFICIELLES)->toBe(['jal', 'greffe']);
});

test('la commune se lit entière, élision et mots liés compris', function (string $texte, ?string $attendu): void {
    fluxTransentrepriseRepond([offreTransentreprise('IDF1', 'HOTEL', 'hotel/ile-de-france/val-doise', $texte)]);

    $this->artisan('annonces:relever')->assertSuccessful();

    expect(Listing::query()->sole()->commune)->toBe($attendu);
})->with([
    'élision' => ['Hôtel situé à L\'Isle-Adam, proche de Paris.', 'L\'Isle-Adam'],
    'article entre tirets' => ['Commerce basé à Villeneuve-sur-Lot.', 'Villeneuve-sur-Lot'],
    'commune annoncée' => ['Commune : Tournus', 'Tournus'],
    'aucune' => ['Belle affaire.', null],
]);
