<?php

use App\Domaines\Commun\Regles\Empreinte;
use App\Domaines\Scores\Ecriture\Empreintes;
use App\Models\CompanyValuation;
use App\Support\CacheKeys;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
 * Recalcul au changement : une ligne dont l'empreinte n'a pas bougé n'est pas recalculée, une ligne
 * sortie du périmètre est retirée (ADR-016).
 */
uses(RefreshDatabase::class);

function valorisationDuSiren(string $siren, ?string $empreinte): CompanyValuation
{
    return CompanyValuation::factory()->create(['company_id' => null, 'siren' => $siren, 'empreinte' => $empreinte]);
}

test('une ligne à l\'empreinte inchangée ne se recalcule pas, une changée ou absente si', function (): void {
    $identique = Empreinte::de(['v1', 3]);
    valorisationDuSiren('111111111', $identique);
    valorisationDuSiren('222222222', Empreinte::de(['v1', 2]));
    valorisationDuSiren('333333333', null);

    $actuelles = [
        '111111111' => $identique,
        '222222222' => Empreinte::de(['v1', 3]),
        '333333333' => $identique,
        '444444444' => $identique,
    ];

    expect(Empreintes::aRecalculer(CompanyValuation::query(), 'siren', $actuelles))->toBe(['222222222', '333333333', '444444444']);
});

test('une ligne dont la clé sort du périmètre est retirée, les autres restent', function (): void {
    valorisationDuSiren('111111111', 'a');
    valorisationDuSiren('222222222', 'b');
    valorisationDuSiren('333333333', 'c');
    $avant = CacheKeys::generationScores();

    $retirees = Empreintes::retirer(CompanyValuation::query()->get(), 'siren', ['222222222']);

    expect($retirees)->toBe(2)
        ->and(CompanyValuation::query()->pluck('siren')->all())->toBe(['222222222'])
        ->and(CacheKeys::generationScores())->toBe($avant + 1);
});

test('rien n\'est retiré, ni la génération changée, quand tout le lot reste dans le périmètre', function (): void {
    valorisationDuSiren('111111111', 'a');
    $avant = CacheKeys::generationScores();

    expect(Empreintes::retirer(CompanyValuation::query()->get(), 'siren', ['111111111']))->toBe(0)
        ->and(CacheKeys::generationScores())->toBe($avant);
});
