<?php

use App\Http\Integrations\AnnuaireEntreprises\Requests\GetCompanyRequest as LireAnnuaire;
use App\Http\Integrations\Pappers\Requests\GetCompanyRequest as LirePappers;
use App\Models\Company;
use App\Services\AnnuaireEntreprisesService;
use App\Services\PappersService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

/*
 * L'Annuaire des entreprises et Pappers n'écrivent plus l'identité des entreprises, qui appartient
 * au domaine de l'identité (ADR-013) : seuls effectifs, établissements, capital et dirigeants.
 */

uses(RefreshDatabase::class);

const IDENTITE_GARDEE = [
    'name' => 'NOM DE L INSEE',
    'address' => '1 RUE DE L INSEE',
    'postal_code' => '75002',
    'city' => 'PARIS',
    'naf_code' => '47.11B',
    'ape_label' => 'Commerce d\'alimentation générale',
    'legal_form' => '5710',
    'creation_date' => '2004-03-15',
    'status' => 'active',
];

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/** @return array<string, mixed> colonnes d'identité relues, aux clés de `IDENTITE_GARDEE` */
function identiteRelue(Company $entreprise): array
{
    $entreprise->refresh();

    return array_merge(
        $entreprise->only(array_keys(IDENTITE_GARDEE)),
        ['creation_date' => $entreprise->creation_date?->format('Y-m-d')],
    );
}

test('l\'Annuaire n\'écrit plus l\'identité, seulement les effectifs et les établissements', function (): void {
    $entreprise = Company::factory()->create(IDENTITE_GARDEE + ['effectifs' => 0]);
    MockClient::global([LireAnnuaire::class => MockResponse::make(['results' => [[
        'siren' => $entreprise->siren,
        'nom_raison_sociale' => 'AUTRE NOM',
        'nom_complet' => 'AUTRE NOM',
        'activite_principale' => '56.10A',
        'nature_juridique' => '5499',
        'date_creation' => '1999-01-01',
        'etat_administratif' => 'C',
        'tranche_effectif_salarie' => '11',
        'nombre_etablissements_ouverts' => 3,
        'siege' => ['adresse' => '9 AUTRE RUE', 'code_postal' => '13002', 'libelle_commune' => 'MARSEILLE'],
    ]]])]);

    expect(app(AnnuaireEntreprisesService::class)->enrichCompany($entreprise))->toBeTrue()
        ->and(identiteRelue($entreprise))->toBe(IDENTITE_GARDEE)
        ->and($entreprise->effectifs)->toBeGreaterThan(0)
        ->and($entreprise->nb_etablissements)->toBe(3);
});

test('Pappers n\'écrit plus l\'identité, seulement le capital et les effectifs', function (): void {
    config(['services.pappers.api_key' => 'cle-de-test']);
    $entreprise = Company::factory()->create(IDENTITE_GARDEE + ['capital' => null, 'effectifs' => 0]);
    MockClient::global([LirePappers::class => MockResponse::make([
        'siren' => $entreprise->siren,
        'nom_entreprise' => 'AUTRE NOM',
        'code_naf' => '56.10A',
        'libelle_code_naf' => 'Restauration traditionnelle',
        'forme_juridique' => 'SARL',
        'date_creation' => '1999-01-01',
        'statut_rcs' => 'Radié',
        'capital' => 5000,
        'effectif_min' => 10,
        'effectif_max' => 19,
        'siege' => ['adresse_ligne_1' => '9 AUTRE RUE', 'code_postal' => '13002', 'ville' => 'MARSEILLE'],
    ])]);

    expect(app(PappersService::class)->enrichCompany($entreprise))->toBeTrue()
        ->and(identiteRelue($entreprise))->toBe(IDENTITE_GARDEE)
        ->and((float) $entreprise->capital)->toBe(5000.0)
        ->and($entreprise->effectifs)->toBe(15);
});
