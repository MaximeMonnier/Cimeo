<?php

use App\Domaines\Commun\Regles\PerimetreSuivi;
use App\Models\Company;
use App\Models\SireneEntreprise;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

const SIREN_ENTREPRISE = '552100554';
const SIREN_RETIREE = '732829320';
const SIREN_EMPLOYEUR = '443061841';
const SIREN_SANS_SALARIE = '123456782';
const SIREN_INCONNU = '356000000';
const SIREN_EMPLOYEUR_ET_ENTREPRISE = '404833048';

/**
 * Entreprises de `companies` (dont une retirée), unités de SIRENE avec et sans salarié, et un
 * employeur qui est aussi une entreprise.
 */
function peuplerLePerimetre(): void
{
    Company::factory()->create(['siren' => SIREN_ENTREPRISE]);
    Company::factory()->create(['siren' => SIREN_RETIREE])->delete();
    Company::factory()->create(['siren' => SIREN_EMPLOYEUR_ET_ENTREPRISE]);

    SireneEntreprise::query()->create(['siren' => SIREN_EMPLOYEUR, 'est_employeur' => true]);
    SireneEntreprise::query()->create(['siren' => SIREN_SANS_SALARIE, 'est_employeur' => false]);
    SireneEntreprise::query()->create(['siren' => SIREN_EMPLOYEUR_ET_ENTREPRISE, 'est_employeur' => true]);
}

test('la requête des SIREN rend les entreprises, retirées comprises, et les employeurs de SIRENE, une fois chacun', function (): void {
    peuplerLePerimetre();

    expect(PerimetreSuivi::requeteSirens()->pluck('siren')->sort()->values()->all())
        ->toBe([SIREN_EMPLOYEUR_ET_ENTREPRISE, SIREN_EMPLOYEUR, SIREN_ENTREPRISE, SIREN_RETIREE]);
});

test('parmi rend ceux du lot qui sont dans le périmètre, dans l\'ordre reçu et sans doublon', function (): void {
    peuplerLePerimetre();

    expect(PerimetreSuivi::parmi([
        SIREN_EMPLOYEUR,
        SIREN_INCONNU,
        SIREN_RETIREE,
        SIREN_SANS_SALARIE,
        SIREN_EMPLOYEUR,
        SIREN_EMPLOYEUR_ET_ENTREPRISE,
        SIREN_ENTREPRISE,
    ]))->toBe([SIREN_EMPLOYEUR, SIREN_RETIREE, SIREN_EMPLOYEUR_ET_ENTREPRISE, SIREN_ENTREPRISE]);
});

test('parmi lit en deux requêtes au plus, quelle que soit la taille du lot, et en aucune pour un lot vide', function (): void {
    peuplerLePerimetre();
    $lot = array_map(fn (int $rang): string => str_pad((string) (400000000 + $rang), 9, '0', STR_PAD_LEFT), range(1, 300));

    DB::enableQueryLog();
    PerimetreSuivi::parmi([...$lot, SIREN_ENTREPRISE, SIREN_EMPLOYEUR]);
    $requetes = count(DB::getQueryLog());

    DB::flushQueryLog();
    PerimetreSuivi::parmi([]);

    expect($requetes)->toBeLessThanOrEqual(2)
        ->and(DB::getQueryLog())->toBe([]);
});

test('parmi ne lit pas SIRENE pour un lot dont toutes les entreprises sont connues', function (): void {
    peuplerLePerimetre();

    DB::enableQueryLog();
    $suivis = PerimetreSuivi::parmi([SIREN_ENTREPRISE, SIREN_RETIREE]);

    expect($suivis)->toBe([SIREN_ENTREPRISE, SIREN_RETIREE])
        ->and(DB::getQueryLog())->toHaveCount(1);
});
