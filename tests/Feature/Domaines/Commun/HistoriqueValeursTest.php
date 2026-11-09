<?php

use App\Domaines\Commun\Provenance\Historique;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Provenance\LigneHistoriqueEssai;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Schema::create('historique_essai', function (Blueprint $table): void {
        $table->temporary();
        $table->id();
        $table->string('siren');
        $table->integer('effectif')->nullable();
        $table->string('source');
        $table->dateTime('debut_le');
        $table->dateTime('fin_le')->nullable();
    });
});

function changerEffectif(int|string|null $effectif, string $le, string $siren = '123456789'): LigneHistoriqueEssai
{
    return Historique::changer(
        LigneHistoriqueEssai::class,
        ['siren' => $siren],
        ['effectif' => $effectif],
        'insee',
        Carbon::parse($le),
    );
}

function fermerEffectif(string $le, string $siren = '123456789'): bool
{
    return Historique::fermer(LigneHistoriqueEssai::class, ['siren' => $siren], Carbon::parse($le));
}

/**
 * @return Collection<int, LigneHistoriqueEssai>
 */
function lignesDEffectif(): Collection
{
    return LigneHistoriqueEssai::query()->orderBy('id')->get();
}

test('une première valeur ouvre une ligne', function (): void {
    $ligne = changerEffectif(10, '2026-01-01 00:00:00');

    expect(lignesDEffectif())->toHaveCount(1)
        ->and($ligne->exists)->toBeTrue()
        ->and($ligne->siren)->toBe('123456789')
        ->and($ligne->effectif)->toBe(10)
        ->and($ligne->source)->toBe('insee')
        ->and($ligne->debut_le->toDateTimeString())->toBe('2026-01-01 00:00:00')
        ->and($ligne->fin_le)->toBeNull();
});

test('une valeur inchangée n\'ajoute aucune ligne', function (int|string $meme): void {
    $premiere = changerEffectif(10, '2026-01-01 00:00:00');

    $rendue = changerEffectif($meme, '2026-02-01 00:00:00');

    expect(lignesDEffectif())->toHaveCount(1)
        ->and($rendue->is($premiere))->toBeTrue()
        ->and($rendue->debut_le->toDateTimeString())->toBe('2026-01-01 00:00:00')
        ->and($rendue->fin_le)->toBeNull();
})->with([
    'même type' => [10],
    'même valeur après cast' => ['10'],
]);

test('une valeur inchangée reste sans effet même datée d\'avant la ligne ouverte', function (): void {
    changerEffectif(10, '2026-02-01 00:00:00');

    changerEffectif(10, '2026-01-01 00:00:00');

    expect(lignesDEffectif())->toHaveCount(1)
        ->and(lignesDEffectif()->first()->debut_le->toDateTimeString())->toBe('2026-02-01 00:00:00');
});

test('une valeur changée ferme l\'ancienne ligne à la date et en ouvre une', function (): void {
    changerEffectif(10, '2026-01-01 00:00:00');

    $nouvelle = changerEffectif(12, '2026-02-01 00:00:00');

    [$ancienne, $ouverte] = lignesDEffectif()->all();

    expect(lignesDEffectif())->toHaveCount(2)
        ->and($ancienne->effectif)->toBe(10)
        ->and($ancienne->fin_le->toDateTimeString())->toBe('2026-02-01 00:00:00')
        ->and($ouverte->effectif)->toBe(12)
        ->and($ouverte->debut_le->toDateTimeString())->toBe('2026-02-01 00:00:00')
        ->and($ouverte->fin_le)->toBeNull()
        ->and($nouvelle->is($ouverte))->toBeTrue();
});

test('une valeur nulle est un changement', function (): void {
    changerEffectif(0, '2026-01-01 00:00:00');

    changerEffectif(null, '2026-02-01 00:00:00');

    expect(lignesDEffectif())->toHaveCount(2)
        ->and(lignesDEffectif()->last()->effectif)->toBeNull();
});

test('une valeur changée ne touche pas les lignes d\'une autre clé', function (): void {
    changerEffectif(10, '2026-01-01 00:00:00', '111111111');

    changerEffectif(12, '2026-02-01 00:00:00', '222222222');

    expect(lignesDEffectif())->toHaveCount(2)
        ->and(lignesDEffectif()->first()->fin_le)->toBeNull();
});

test('une fermeture sans nouvelle valeur ferme la ligne ouverte', function (): void {
    changerEffectif(10, '2026-01-01 00:00:00');

    expect(fermerEffectif('2026-02-01 00:00:00'))->toBeTrue();

    expect(lignesDEffectif())->toHaveCount(1)
        ->and(lignesDEffectif()->first()->fin_le->toDateTimeString())->toBe('2026-02-01 00:00:00');
});

test('une fermeture sans ligne ouverte rend faux', function (): void {
    expect(fermerEffectif('2026-02-01 00:00:00'))->toBeFalse();
});

test('après une fermeture, une valeur ouvre une nouvelle ligne', function (): void {
    changerEffectif(10, '2026-01-01 00:00:00');
    fermerEffectif('2026-02-01 00:00:00');

    changerEffectif(10, '2026-03-01 00:00:00');

    expect(lignesDEffectif())->toHaveCount(2)
        ->and(lignesDEffectif()->last()->fin_le)->toBeNull();
});

test('une date antérieure à la ligne ouverte est refusée sans rien écrire', function (): void {
    changerEffectif(10, '2026-02-01 00:00:00');

    expect(fn () => changerEffectif(12, '2026-01-01 00:00:00'))->toThrow(LogicException::class);

    expect(lignesDEffectif())->toHaveCount(1)
        ->and(lignesDEffectif()->first()->effectif)->toBe(10)
        ->and(lignesDEffectif()->first()->fin_le)->toBeNull();
});

test('une fermeture datée d\'avant la ligne ouverte est refusée', function (): void {
    changerEffectif(10, '2026-02-01 00:00:00');

    expect(fn () => fermerEffectif('2026-01-01 00:00:00'))->toThrow(LogicException::class);

    expect(lignesDEffectif()->first()->fin_le)->toBeNull();
});

test('deux lignes ouvertes pour une même clé sont refusées', function (): void {
    foreach ([10, 12] as $effectif) {
        LigneHistoriqueEssai::query()->create([
            'siren' => '123456789',
            'effectif' => $effectif,
            'source' => 'insee',
            'debut_le' => '2026-01-01 00:00:00',
        ]);
    }

    expect(fn () => changerEffectif(14, '2026-02-01 00:00:00'))->toThrow(LogicException::class);

    expect(lignesDEffectif())->toHaveCount(2)
        ->and(lignesDEffectif()->whereNull('fin_le'))->toHaveCount(2);
});
