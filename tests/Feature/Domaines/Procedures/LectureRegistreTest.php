<?php

use App\Domaines\Commun\AppelsExternes\Bodacc\LireAnnoncesDuJour;
use App\Domaines\Procedures\Ecriture\AnnoncesRegistre;
use App\Domaines\Procedures\Regles\LectureAnnonce;
use App\Models\BodaccScan;
use App\Models\TacheAvancement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Tests\Support\BodaccPayload;

uses(RefreshDatabase::class);

const LECTURE_DU_REGISTRE = 'procedures:lire-annonces-bodacc';

afterEach(function (): void {
    MockClient::destroyGlobal();
});

test('sans cp, l\'adresse et le code postal viennent de adresseSiegeSocial', function (): void {
    $colonnes = LectureAnnonce::registre(Arr::except(BodaccPayload::champsModification([
        'adresseSiegeSocial' => '12 rue de la Paix 75002 Paris',
    ]), ['cp', 'ville']));

    expect($colonnes['adresse_siege'])->toBe('12 rue de la Paix 75002 Paris')
        ->and($colonnes['code_postal'])->toBe('75002');
});

test('le prix se lit dans une liste d\'établissements et ignore un montant au plafond', function (): void {
    $colonnes = LectureAnnonce::registre(BodaccPayload::champsCession([
        'listeetablissements' => json_encode(['etablissement' => [
            ['origineFonds' => 'Fonds acquis au prix de 500 000 000 euros'],
            ['origineFonds' => 'Fonds acquis au prix de 12 500,50 euros'],
        ]], JSON_UNESCAPED_UNICODE),
    ]));

    expect($colonnes['prix_cession'])->toBe(12501);
});

test('un SIREN d\'acquéreur mal formé ne donne ni SIREN ni nom d\'acquéreur', function (): void {
    $colonnes = LectureAnnonce::registre(BodaccPayload::champsCession([
        'listepersonnes' => json_encode(['personne' => [
            'numeroImmatriculation' => ['numeroIdentification' => '442 896'],
            'denomination' => 'PAQUEBOT',
        ]], JSON_UNESCAPED_UNICODE),
    ]));

    expect($colonnes['siren_acheteur'])->toBeNull()
        ->and($colonnes['nom_acheteur'])->toBeNull();
});

test('une annonce sans id ne reprend pas une ligne ancienne sans annonce_id', function (): void {
    $ancienne = BodaccScan::factory()->create(['annonce_id' => null, 'siren' => '732829320', 'raison_sociale' => 'ANCIENNE']);

    AnnoncesRegistre::ecrire(Arr::except(BodaccPayload::champsModification(), 'id'));

    expect(BodaccScan::query()->count())->toBe(2)
        ->and($ancienne->refresh()->raison_sociale)->toBe('ANCIENNE')
        ->and($ancienne->siren)->toBe('732829320');
});

test('un SIREN mal formé du registre n\'est pas écrit, n\'est pas un échec et se compte à part', function (string $registre): void {
    Log::spy();
    Date::setTestNow('2026-11-08 10:00:00');
    Sleep::fake(syncWithCarbon: true);
    TacheAvancement::query()->create(['tache' => LECTURE_DU_REGISTRE, 'position' => '2026-11-06']);
    $annonces = [BodaccPayload::modification(['id' => 'MAL', 'registre' => $registre]), BodaccPayload::modification()];
    MockClient::global([
        LireAnnoncesDuJour::class => fn (PendingRequest $attente): MockResponse => MockResponse::make(
            $attente->query()->get('refine.familleavis') === 'modification'
                ? ['nhits' => 2, 'records' => $annonces]
                : ['nhits' => 0, 'records' => []],
        ),
    ]);

    expect(Artisan::call(LECTURE_DU_REGISTRE))->toBe(0)
        ->and(Artisan::output())->toContain('annonces au SIREN mal formé : 1')
        ->and(BodaccScan::query()->pluck('annonce_id')->all())->toBe(['B202500226'])
        ->and(Artisan::all()[LECTURE_DU_REGISTRE]->bilan()->echecs)->toBe(0)
        ->and(TacheAvancement::query()->where('tache', LECTURE_DU_REGISTRE)->value('position'))->toBe('2026-11-07');

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message, array $contexte): bool => str_contains($message, 'SIREN mal formé') && $contexte['annonce'] === 'MAL' && $contexte['siren'] === $registre)
        ->once();
})->with(['trop court' => '1234567', 'avec des lettres' => 'ABC123456', 'clé fausse' => '552100555']);
