<?php

use App\Console\Commands\WarmVendeursCommand;
use App\Models\HistoriqueTrancheEffectif;
use App\Models\SireneEntreprise;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;

/*
 * `vendeur:warm` réchauffe les pages du module Vendeur après la chaîne de nuit (ADR-016) : leurs clés portent la
 * génération des scores, qu'une écriture du domaine change.
 */
uses(RefreshDatabase::class);

const JOUR_DU_RECHAUFFAGE = '2026-12-03 10:00:00';

beforeEach(function (): void {
    Date::setTestNow(JOUR_DU_RECHAUFFAGE);
    CarbonImmutable::setTestNow(JOUR_DU_RECHAUFFAGE);
});

afterEach(function (): void {
    Date::setTestNow();
    CarbonImmutable::setTestNow();
});

/** @return list<string> les clés de la vue par défaut absentes du cache */
function clesFroides(): array
{
    return array_values(array_filter(WarmVendeursCommand::cles(), fn (string $cle): bool => ! Cache::has($cle)));
}

test('vendeur:warm met en cache chaque page de la vue par défaut', function (): void {
    expect(clesFroides())->toBe(WarmVendeursCommand::cles())
        ->and(Artisan::call('vendeur:warm'))->toBe(0)
        ->and(clesFroides())->toBe([]);
});

test('une écriture des scores périme les pages du module Vendeur', function (): void {
    Artisan::call('vendeur:warm');
    $avant = WarmVendeursCommand::cles();

    HistoriqueTrancheEffectif::query()->create(['siren' => '552100554', 'tranche_effectif' => '12', 'source' => 'sirene', 'debut_le' => '2023-01-01', 'fin_le' => null]);
    SireneEntreprise::query()->forceCreate([
        'siren' => '552100554', 'raison_sociale' => 'Boulangerie', 'categorie_juridique' => '5710', 'code_naf' => '47.11Z', 'est_employeur' => true,
        'tranche_effectif' => '12', 'code_postal' => '75008', 'ville' => 'Paris', 'departement' => '75', 'date_creation' => '2010-01-01',
        'imported_at' => '2026-11-01 00:00:00',
    ]);
    Artisan::call('scores:calculer-vendeurs');

    expect(array_intersect(WarmVendeursCommand::cles(), $avant))->toBe([])
        ->and(clesFroides())->toBe(WarmVendeursCommand::cles());

    Artisan::call('vendeur:warm');

    expect(clesFroides())->toBe([]);
});
