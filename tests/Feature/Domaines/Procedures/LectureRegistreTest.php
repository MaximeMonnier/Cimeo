<?php

use App\Domaines\Procedures\Ecriture\AnnoncesRegistre;
use App\Domaines\Procedures\Regles\LectureAnnonce;
use App\Models\BodaccScan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Tests\Support\BodaccPayload;

uses(RefreshDatabase::class);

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

test('un registre qui n\'est pas un SIREN à neuf chiffres n\'est pas écrit', function (string $registre): void {
    expect(AnnoncesRegistre::ecrire(BodaccPayload::champsModification(['registre' => $registre])))->toBe('sans_siren')
        ->and(BodaccScan::query()->count())->toBe(0);
})->with(['trop court' => '1234567', 'avec des lettres' => 'ABC123456']);
