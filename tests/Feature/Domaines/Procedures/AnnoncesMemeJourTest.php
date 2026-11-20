<?php

use App\Domaines\Procedures\Ecriture\AnnoncesRegistre;
use App\Models\BodaccAnnouncement;
use App\Models\BodaccScan;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BodaccPayload;

uses(RefreshDatabase::class);

test('deux modifications d\'un même SIREN parues le même jour font deux lignes', function (): void {
    AnnoncesRegistre::ecrire(BodaccPayload::champsModification(['id' => 'B202500301', 'numeroannonce' => 301]));
    AnnoncesRegistre::ecrire(BodaccPayload::champsModification(['id' => 'B202500302', 'numeroannonce' => 302]));

    $lignes = BodaccScan::query()->orderBy('annonce_id')->get();

    expect($lignes->pluck('annonce_id')->all())->toBe(['B202500301', 'B202500302'])
        ->and($lignes->pluck('siren')->unique()->count())->toBe(1)
        ->and($lignes->pluck('date_publication')->map->toDateString()->unique()->count())->toBe(1);
});

test('la base refuse une deuxième ligne de même identifiant d\'annonce', function (): void {
    BodaccAnnouncement::query()->create(['external_id' => 'identifiant-partage']);
    BodaccScan::factory()->create(['annonce_id' => 'B202500303']);

    expect(fn () => BodaccAnnouncement::query()->create(['external_id' => 'identifiant-partage']))
        ->toThrow(UniqueConstraintViolationException::class)
        ->and(fn () => BodaccScan::factory()->create(['annonce_id' => 'B202500303']))
        ->toThrow(UniqueConstraintViolationException::class);
});
