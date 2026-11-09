<?php

use App\Domaines\Commun\Provenance\Provenance;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Provenance\LigneProvenanceEssai;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Schema::create('provenance_essai', function (Blueprint $table): void {
        $table->temporary();
        $table->id();
        $table->string('nom')->nullable();
        $table->string('nom_source')->nullable();
        $table->dateTime('nom_maj_le')->nullable();
        $table->string('ville')->nullable();
        $table->string('identite_source')->nullable();
        $table->dateTime('identite_maj_le')->nullable();
    });
});

/**
 * @param  array<string, mixed>  $attributs
 */
function ligneDeProvenance(array $attributs = []): LigneProvenanceEssai
{
    $id = LigneProvenanceEssai::query()->create($attributs)->getKey();

    return LigneProvenanceEssai::query()->findOrFail($id);
}

function dateDeProvenance(): Carbon
{
    return Carbon::parse('2026-03-01 10:00:00');
}

test('un groupe est écrit avec ses valeurs, sa source et sa date', function (): void {
    $ligne = new LigneProvenanceEssai;

    Provenance::ecrire($ligne, 'identite', ['nom' => 'Acme', 'ville' => 'Lyon'], 'insee', dateDeProvenance());

    $relue = LigneProvenanceEssai::query()->sole();

    expect($relue->nom)->toBe('Acme')
        ->and($relue->ville)->toBe('Lyon')
        ->and($relue->identite_source)->toBe('insee')
        ->and($relue->identite_maj_le->toDateTimeString())->toBe('2026-03-01 10:00:00');
});

test('un complément remplit une valeur vide avec sa source et sa date', function (?string $vide): void {
    $ligne = ligneDeProvenance(['nom' => $vide]);

    expect(Provenance::completer($ligne, 'nom', 'Acme', 'inpi', dateDeProvenance()))->toBeTrue();

    $relue = $ligne->fresh();

    expect($relue->nom)->toBe('Acme')
        ->and($relue->nom_source)->toBe('inpi')
        ->and($relue->nom_maj_le->toDateTimeString())->toBe('2026-03-01 10:00:00')
        ->and($relue->identite_source)->toBeNull();
})->with([
    'valeur nulle' => [null],
    'texte vide' => [''],
]);

test('un complément ne remplace pas une valeur présente', function (): void {
    $ligne = ligneDeProvenance(['nom' => 'Acme']);

    expect(Provenance::completer($ligne, 'nom', 'Autre', 'inpi', dateDeProvenance()))->toBeFalse()
        ->and($ligne->isDirty())->toBeFalse();

    $relue = $ligne->fresh();

    expect($relue->nom)->toBe('Acme')
        ->and($relue->nom_source)->toBeNull()
        ->and($relue->nom_maj_le)->toBeNull();
});

test('un complément vide n\'écrit rien', function (): void {
    $ligne = ligneDeProvenance();

    expect(Provenance::completer($ligne, 'nom', '', 'inpi', dateDeProvenance()))->toBeFalse();

    $relue = $ligne->fresh();

    expect($relue->nom)->toBeNull()
        ->and($relue->nom_source)->toBeNull();
});

test('un complément sur une colonne qui n\'en a pas est refusé', function (): void {
    $ligne = ligneDeProvenance();

    Provenance::completer($ligne, 'ville', 'Lyon', 'inpi', dateDeProvenance());
})->throws(LogicException::class, "La colonne ville n'a pas de complément.");

test('la source principale reprend une colonne complétée', function (): void {
    $ligne = ligneDeProvenance(['nom' => 'Complément', 'nom_source' => 'inpi', 'nom_maj_le' => '2026-01-01 00:00:00']);

    Provenance::ecrire($ligne, 'identite', ['nom' => 'Acme'], 'insee', dateDeProvenance());

    $relue = $ligne->fresh();

    expect($relue->nom)->toBe('Acme')
        ->and($relue->nom_source)->toBeNull()
        ->and($relue->nom_maj_le)->toBeNull()
        ->and($relue->identite_source)->toBe('insee');
});

test('une valeur vide de la source principale garde le complément', function (?string $vide): void {
    $ligne = ligneDeProvenance(['nom' => 'Complément', 'nom_source' => 'inpi', 'nom_maj_le' => '2026-01-01 00:00:00']);

    Provenance::ecrire($ligne, 'identite', ['nom' => $vide, 'ville' => 'Lyon'], 'insee', dateDeProvenance());

    $relue = $ligne->fresh();

    expect($relue->nom)->toBe('Complément')
        ->and($relue->nom_source)->toBe('inpi')
        ->and($relue->nom_maj_le->toDateTimeString())->toBe('2026-01-01 00:00:00')
        ->and($relue->ville)->toBe('Lyon')
        ->and($relue->identite_source)->toBe('insee');
})->with([
    'valeur nulle' => [null],
    'texte vide' => [''],
]);

test('une valeur vide sans complément est posée', function (): void {
    $ligne = ligneDeProvenance(['nom' => 'Acme', 'ville' => 'Lyon']);

    Provenance::ecrire($ligne, 'identite', ['nom' => null, 'ville' => null], 'insee', dateDeProvenance());

    $relue = $ligne->fresh();

    expect($relue->nom)->toBeNull()
        ->and($relue->ville)->toBeNull();
});

test('une écriture sans source est refusée', function (): void {
    $ligne = ligneDeProvenance(['nom' => 'Acme']);

    expect(fn () => Provenance::ecrire($ligne, 'identite', ['nom' => 'Autre'], '', dateDeProvenance()))
        ->toThrow(InvalidArgumentException::class);

    expect($ligne->fresh()->nom)->toBe('Acme');
});

test('un complément sans source est refusé', function (): void {
    $ligne = ligneDeProvenance();

    expect(fn () => Provenance::completer($ligne, 'nom', 'Acme', '', dateDeProvenance()))
        ->toThrow(InvalidArgumentException::class);

    expect($ligne->fresh()->nom)->toBeNull();
});
