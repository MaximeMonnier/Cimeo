<?php

use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Models\Company;
use App\Models\RattachementEnAttente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

const SIREN_VALIDE = '552100554';
const SIREN_VALIDE_AUTRE = '732829320';
const SIREN_VALIDE_TROISIEME = '443061841';

test('une entreprise existante est rendue, sans ligne en attente', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_VALIDE]);

    $rendue = Rattachement::entreprise(SIREN_VALIDE, 'procedures');

    expect($rendue?->id)->toBe($entreprise->id)
        ->and(RattachementEnAttente::query()->count())->toBe(0);
});

test('une entreprise retirée est rendue et reste retirée', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_VALIDE]);
    $entreprise->delete();

    $rendue = Rattachement::entreprise(SIREN_VALIDE, 'procedures');

    expect($rendue?->id)->toBe($entreprise->id)
        ->and($rendue?->trashed())->toBeTrue()
        ->and(Company::withTrashed()->findOrFail($entreprise->id)->trashed())->toBeTrue()
        ->and(RattachementEnAttente::query()->count())->toBe(0);
});

test('un SIREN sans entreprise rend null et ouvre une ligne en attente', function (): void {
    $this->travelTo(Carbon::parse('2026-11-07 10:00:00'));

    $rendue = Rattachement::entreprise(SIREN_VALIDE, 'procedures');

    $ligne = RattachementEnAttente::query()->sole();

    expect($rendue)->toBeNull()
        ->and($ligne->siren)->toBe(SIREN_VALIDE)
        ->and($ligne->domaine)->toBe('procedures')
        ->and($ligne->premiere_vue_le->toDateTimeString())->toBe('2026-11-07 10:00:00')
        ->and($ligne->derniere_vue_le->toDateTimeString())->toBe('2026-11-07 10:00:00');
});

test('un même SIREN vu deux fois par un domaine garde une ligne et sa première date', function (): void {
    $this->travelTo(Carbon::parse('2026-11-07 10:00:00'));
    Rattachement::entreprise(SIREN_VALIDE, 'procedures');

    $this->travelTo(Carbon::parse('2026-11-08 12:30:00'));
    Rattachement::entreprise(SIREN_VALIDE, 'procedures');

    $ligne = RattachementEnAttente::query()->sole();

    expect($ligne->premiere_vue_le->toDateTimeString())->toBe('2026-11-07 10:00:00')
        ->and($ligne->derniere_vue_le->toDateTimeString())->toBe('2026-11-08 12:30:00');
});

test('un même SIREN vu par un autre domaine ouvre une seconde ligne', function (): void {
    Rattachement::entreprise(SIREN_VALIDE, 'procedures');
    Rattachement::entreprise(SIREN_VALIDE, 'comptes');

    expect(RattachementEnAttente::query()->orderBy('domaine')->pluck('domaine')->all())
        ->toBe(['comptes', 'procedures']);
});

test('les espaces du SIREN sont retirés', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_VALIDE]);

    expect(Rattachement::entreprise('552 100 554', 'procedures')?->id)->toBe($entreprise->id);

    Rattachement::entreprise('732 829 320', 'procedures');

    expect(RattachementEnAttente::query()->sole()->siren)->toBe(SIREN_VALIDE_AUTRE);
});

test('un SIREN invalide lève SirenInvalide sans rien écrire', function (string $siren): void {
    try {
        Rattachement::entreprise($siren, 'procedures');
        $this->fail('SirenInvalide attendue.');
    } catch (SirenInvalide $erreur) {
        expect($erreur->siren)->toBe($siren);
    }

    expect(RattachementEnAttente::query()->count())->toBe(0)
        ->and(Company::withTrashed()->count())->toBe(0);
})->with([
    '8 chiffres' => '55210055',
    '10 chiffres' => '5521005540',
    'lettres' => '55210055A',
    'vide' => '',
    'que des zéros' => '000000000',
    'clé fausse' => '552100555',
]);

test('la clé de Luhn complète huit chiffres en un SIREN que valider accepte', function (string $siren): void {
    expect(Rattachement::cleDeLuhn(substr($siren, 0, 8)))->toBe((int) $siren[8])
        ->and(Rattachement::valider($siren))->toBe($siren);
})->with(['552100554', '732829320', '443061841', '404833048', '123456782']);

test('la fabrique des entreprises tire des SIREN valides', function (): void {
    foreach (Company::factory()->count(50)->make() as $entreprise) {
        expect(Rattachement::valider($entreprise->siren))->toBe($entreprise->siren);
    }
});

test('aucune entreprise n\'est créée, quel que soit le cas', function (): void {
    Company::factory()->create(['siren' => SIREN_VALIDE]);

    Rattachement::entreprise(SIREN_VALIDE, 'procedures');
    Rattachement::entreprise(SIREN_VALIDE_AUTRE, 'procedures');
    Rattachement::entreprise(SIREN_VALIDE_AUTRE, 'procedures');
    Rattachement::entreprise(SIREN_VALIDE_AUTRE, 'comptes');

    expect(Company::withTrashed()->pluck('siren')->all())->toBe([SIREN_VALIDE]);
});

test('enAttente rend les SIREN du plus ancien au plus récent, puis par ligne', function (): void {
    $this->travelTo(Carbon::parse('2026-11-08 10:00:00'));
    Rattachement::entreprise(SIREN_VALIDE, 'procedures');

    $this->travelTo(Carbon::parse('2026-11-07 10:00:00'));
    Rattachement::entreprise(SIREN_VALIDE_AUTRE, 'procedures');
    Rattachement::entreprise(SIREN_VALIDE_TROISIEME, 'procedures');

    expect(Rattachement::enAttente()->pluck('siren')->all())
        ->toBe([SIREN_VALIDE_AUTRE, SIREN_VALIDE_TROISIEME, SIREN_VALIDE]);
});

test('enAttente se limite au domaine demandé', function (): void {
    Rattachement::entreprise(SIREN_VALIDE, 'procedures');
    Rattachement::entreprise(SIREN_VALIDE_AUTRE, 'comptes');

    expect(Rattachement::enAttente('comptes')->pluck('siren')->all())->toBe([SIREN_VALIDE_AUTRE]);
});

test('retirer supprime toutes les lignes d\'un SIREN et rend leur nombre', function (): void {
    Rattachement::entreprise(SIREN_VALIDE, 'procedures');
    Rattachement::entreprise(SIREN_VALIDE, 'comptes');
    Rattachement::entreprise(SIREN_VALIDE_AUTRE, 'procedures');

    expect(Rattachement::retirer(SIREN_VALIDE))->toBe(2)
        ->and(Rattachement::retirer(SIREN_VALIDE))->toBe(0)
        ->and(RattachementEnAttente::query()->pluck('siren')->all())->toBe([SIREN_VALIDE_AUTRE]);
});

test('correspondances rend l\'id de chaque SIREN, retirées comprises, sans rien écrire', function (): void {
    $active = Company::factory()->create(['siren' => SIREN_VALIDE]);
    $retiree = Company::factory()->create(['siren' => SIREN_VALIDE_AUTRE]);
    $retiree->delete();

    $correspondances = Rattachement::correspondances([SIREN_VALIDE, '732 829 320', SIREN_VALIDE_TROISIEME]);

    expect($correspondances)->toBe([SIREN_VALIDE => $active->id, SIREN_VALIDE_AUTRE => $retiree->id])
        ->and(RattachementEnAttente::query()->count())->toBe(0)
        ->and(Company::withTrashed()->count())->toBe(2)
        ->and(Rattachement::correspondances([]))->toBe([]);
});

test('correspondances refuse un SIREN mal formé du lot', function (): void {
    Company::factory()->create(['siren' => SIREN_VALIDE]);

    expect(fn () => Rattachement::correspondances([SIREN_VALIDE, '552100555']))
        ->toThrow(SirenInvalide::class);
});
