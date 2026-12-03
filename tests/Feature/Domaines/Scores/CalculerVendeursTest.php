<?php

use App\Domaines\Dirigeants\Regles\Mandat;
use App\Domaines\Scores\Ecriture\Colonnes;
use App\Domaines\Scores\Ecriture\PopulationALaDate;
use App\Domaines\Scores\Ecriture\Vendeurs;
use App\Domaines\Scores\Regles\JourDuCalcul;
use App\Domaines\Scores\Taches\CalculerVendeurs;
use App\Models\BodaccScan;
use App\Models\Company;
use App\Models\CompanyOfficer;
use App\Models\CompanyValuation;
use App\Models\FinancialData;
use App\Models\HistoriqueTrancheEffectif;
use App\Models\Listing;
use App\Models\OpportunityScore;
use App\Models\SireneEntreprise;
use App\Models\TacheAvancement;
use App\Models\VendeurPotentiel;
use App\Models\VendeurScore;
use App\Models\Vente;
use App\Support\CacheKeys;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/*
 * `scores:calculer-vendeurs` écrit la population vendeur et la note de chaque vendeur (ADR-016) : une ligne par
 * SIREN dans `vendeur_potentiels` et `vendeur_scores`, réécrite seulement si son empreinte change.
 */
uses(RefreshDatabase::class);

const JOUR_DU_CALCUL = '2026-12-03 10:00:00';

beforeEach(function (): void {
    Date::setTestNow(JOUR_DU_CALCUL);
    CarbonImmutable::setTestNow(JOUR_DU_CALCUL);
});

afterEach(function (): void {
    Date::setTestNow();
    CarbonImmutable::setTestNow();
});

/**
 * Une entreprise du stock, employeuse (tranche 12) depuis 2023.
 *
 * @param  array<string, mixed>  $stock
 */
function unVendeur(string $siren, array $stock = []): SireneEntreprise
{
    HistoriqueTrancheEffectif::query()->create(['siren' => $siren, 'tranche_effectif' => '12', 'source' => 'sirene', 'debut_le' => '2023-01-01', 'fin_le' => null]);

    return SireneEntreprise::query()->forceCreate($stock + [
        'siren' => $siren, 'raison_sociale' => 'Boulangerie du stock', 'categorie_juridique' => '5710', 'code_naf' => '47.11Z', 'est_employeur' => true,
        'tranche_effectif' => '12', 'code_postal' => '75008', 'ville' => 'Paris', 'departement' => '75', 'date_creation' => '2010-01-01',
        'imported_at' => '2026-11-01 00:00:00',
    ]);
}

function lancerLeCalculDesVendeurs(): string
{
    Artisan::call('scores:calculer-vendeurs');

    return Artisan::output();
}

function leVendeur(string $siren): ?VendeurPotentiel
{
    return VendeurPotentiel::query()->where('siren', $siren)->first();
}

function modificationPubliee(string $siren, string $jour, string $texte): void
{
    BodaccScan::factory()->create(['siren' => $siren, 'type_annonce' => 'modification', 'date_publication' => $jour, 'bodacc_raw' => ['fields' => ['modificationsgenerales' => $texte]]]);
}

function uneValorisation(string $siren, int $mediane, string $base = 'comptes_recents'): CompanyValuation
{
    return CompanyValuation::query()->create([
        'siren' => $siren, 'valuation_min' => $mediane - 50, 'valuation_median' => $mediane, 'valuation_max' => $mediane + 50,
        'confidence' => 'medium', 'methods_used' => [], 'base' => $base, 'calculated_at' => '2026-12-01 00:00:00',
    ]);
}

test('un vendeur écrit sa ligne et son score, pour le barème de l\'ADR-016', function (): void {
    unVendeur('552100554');
    modificationPubliee('552100554', '2025-06-10', 'Modification du capital social');

    lancerLeCalculDesVendeurs();

    $ligne = leVendeur('552100554');
    $score = VendeurScore::query()->where('siren', '552100554')->firstOrFail();

    expect($ligne->vendeur_score)->toBe(27)
        ->and($ligne->vendeur_level)->toBe('probable')
        ->and($ligne->vendeur_confidence)->toBe('medium')
        ->and($ligne->is_patrimonial)->toBe(0)
        ->and($ligne->signal_capital)->toBe(1)
        ->and($ligne->nb_signaux)->toBe(1)
        ->and($ligne->dernier_signal)->toBe('2025-06-10')
        ->and($ligne->types_signaux)->toBe('capital')
        ->and($ligne->empreinte)->toHaveLength(32)
        ->and($score->score)->toBe(27)
        ->and($score->level)->toBe('probable')
        ->and($score->empreinte)->toBe($ligne->empreinte)
        ->and($score->details['changement_de_capital'])->toMatchArray(['score' => 27, 'max' => 27]);
});

test('dirigeant principal seul : nom, fonction et naissance sont ceux d\'un seul mandat', function (): void {
    unVendeur('552100554');
    // L'ancien code prenait le plus grand nom, la plus grande fonction et la plus grande naissance, de mandats différents.
    CompanyOfficer::factory()->create([
        'company_id' => null, 'siren' => '552100554', 'name' => 'DUPONT Jean', 'role' => 'Président', 'type' => Mandat::PERSONNE_PHYSIQUE,
        'role_code' => '73', 'birth_date' => '1962-03-15', 'appointment_date' => '2015-01-01', 'removal_date' => null, 'is_active' => true, 'dirigeants_source' => 'rne',
    ]);
    CompanyOfficer::factory()->create([
        'company_id' => null, 'siren' => '552100554', 'name' => 'MARTIN Paul', 'role' => 'Directeur général', 'type' => Mandat::PERSONNE_PHYSIQUE,
        'role_code' => '30', 'birth_date' => '1990-07-01', 'appointment_date' => '2018-01-01', 'removal_date' => null, 'is_active' => true, 'dirigeants_source' => 'rne',
    ]);

    lancerLeCalculDesVendeurs();

    expect(leVendeur('552100554')->only(['nom_dirigeant', 'fonction_dirigeant', 'date_naissance_dirigeant', 'age_dirigeant']))
        ->toBe(['nom_dirigeant' => 'DUPONT Jean', 'fonction_dirigeant' => 'Président', 'date_naissance_dirigeant' => '1962-03', 'age_dirigeant' => 64]);
});

test('date de création d\'un score gardée à sa mise à jour (R54)', function (): void {
    unVendeur('552100554');
    lancerLeCalculDesVendeurs();
    VendeurScore::query()->where('siren', '552100554')->toBase()->update(['created_at' => '2020-01-01 00:00:00', 'calculated_at' => '2020-01-01 00:00:00']);

    uneValorisation('552100554', 1_000_000);
    lancerLeCalculDesVendeurs();

    $score = VendeurScore::query()->where('siren', '552100554')->firstOrFail();

    expect($score->created_at->toDateTimeString())->toBe('2020-01-01 00:00:00')
        ->and($score->calculated_at->toDateTimeString())->toBe('2026-12-03 10:00:00')
        ->and($score->updated_at->toDateTimeString())->toBe('2026-12-03 10:00:00');
});

test('lots par clé sans ligne sautée (R41)', function (): void {
    // Trois lots de 1000 : un parcours par décalage sur une sélection qui rétrécit en sauterait.
    $stock = [];
    $historique = [];

    for ($i = 1; $i <= 2001; $i++) {
        $siren = (string) (100_000_000 + $i);
        $stock[] = [
            'siren' => $siren, 'categorie_juridique' => '5710', 'code_naf' => '47.11Z', 'est_employeur' => true, 'tranche_effectif' => '12',
            'imported_at' => '2026-11-01 00:00:00',
        ];
        $historique[] = ['siren' => $siren, 'tranche_effectif' => '12', 'source' => 'sirene', 'debut_le' => '2023-01-01', 'fin_le' => null];
    }

    foreach (array_chunk($stock, 500) as $lot) {
        SireneEntreprise::query()->insert($lot);
    }

    foreach (array_chunk($historique, 500) as $lot) {
        HistoriqueTrancheEffectif::query()->insert($lot);
    }

    $sortie = lancerLeCalculDesVendeurs();

    expect(VendeurPotentiel::query()->count())->toBe(2001)
        ->and(VendeurScore::query()->count())->toBe(2001)
        ->and($sortie)->toContain('lignes écrites : 2001, retirées : 0')
        ->and(lancerLeCalculDesVendeurs())->toContain('lignes écrites : 0, retirées : 0');
});

test('lots par clé sans ligne sautée, aussi quand le parcours retire ses lignes (R41)', function (): void {
    // 2001 lignes dont le SIREN n'est plus candidat : un parcours par décalage sur cette sélection qui rétrécit en sauterait.
    $lignes = [];

    for ($i = 1; $i <= 2001; $i++) {
        $lignes[] = ['siren' => (string) (200_000_000 + $i), 'vendeur_score' => 10];
    }

    foreach (array_chunk($lignes, 500) as $lot) {
        VendeurPotentiel::query()->insert($lot);
    }

    $sortie = lancerLeCalculDesVendeurs();

    expect(VendeurPotentiel::query()->count())->toBe(0)
        ->and($sortie)->toContain('retirées : 2001');
});

test('un SIREN numérique est lié en texte : un entier ferait ignorer l\'index de sa colonne', function (): void {
    unVendeur('552100554');
    $liaisons = [];
    DB::listen(function ($requete) use (&$liaisons): void {
        if (in_array(552100554, $requete->bindings, true)) {
            $liaisons[] = $requete->sql;
        }
    });

    Vendeurs::calculer(['552100554'], JourDuCalcul::aujourdhui());

    expect(VendeurPotentiel::query()->count())->toBe(1)
        ->and($liaisons)->toBe([]);
});

test('les ventes qui suivent un jour se cherchent par un SIREN en texte', function (): void {
    Vente::query()->create(['siren' => '552100554', 'preuve' => Vente::PRESSE, 'vendue_le' => '2027-01-10', 'reference' => 'article-1']);
    $liaisons = [];
    DB::listen(function ($requete) use (&$liaisons): void {
        if (in_array(552100554, $requete->bindings, true)) {
            $liaisons[] = $requete->sql;
        }
    });

    // Les clés d'un tableau PHP rendent un SIREN numérique en entier.
    $ventes = PopulationALaDate::ventesSuivantes(array_keys(['552100554' => true]), CarbonImmutable::parse('2026-12-03'));

    expect($ventes)->toBe(['552100554' => [Vente::PRESSE]])
        ->and($liaisons)->toBe([]);
});

test('SIREN sorti de la population retiré des deux tables, la génération des scores changée', function (): void {
    unVendeur('552100554');
    unVendeur('732829320');
    unVendeur('853096303');
    unVendeur('442896270');
    lancerLeCalculDesVendeurs();
    expect(VendeurPotentiel::query()->count())->toBe(4)->and(VendeurScore::query()->count())->toBe(4);

    // 732… vend : exclu, encore candidat. 853… quitte le stock : plus candidat. 442… sort du stock et de l'historique des tranches.
    Vente::query()->create(['siren' => '732829320', 'preuve' => Vente::PRESSE, 'vendue_le' => '2026-06-01', 'reference' => 'article-1']);
    SireneEntreprise::query()->where('siren', '853096303')->delete();
    SireneEntreprise::query()->where('siren', '442896270')->delete();
    HistoriqueTrancheEffectif::query()->where('siren', '442896270')->delete();
    $generation = CacheKeys::generationScores();

    $sortie = lancerLeCalculDesVendeurs();

    expect(VendeurPotentiel::query()->pluck('siren')->all())->toBe(['552100554'])
        ->and(VendeurScore::query()->pluck('siren')->all())->toBe(['552100554'])
        ->and($sortie)->toContain('retirées : 3')
        ->and(CacheKeys::generationScores())->toBeGreaterThan($generation);
});

test('un score sans vendeur, reliquat de l\'ancien calcul, est retiré', function (): void {
    unVendeur('552100554');
    VendeurScore::query()->create([
        'siren' => '999999999', 'score' => 80, 'level' => 'tres_probable', 'confidence' => 'high', 'details' => [], 'recommendation' => 'ancien', 'calculated_at' => '2026-01-01 00:00:00',
    ]);

    $sortie = lancerLeCalculDesVendeurs();

    expect(VendeurScore::query()->pluck('siren')->all())->toBe(['552100554'])
        ->and($sortie)->toContain('scores sans vendeur retirés : 1');
});

test('société de détention gardée marquée sans score', function (): void {
    unVendeur('552100554', ['categorie_juridique' => '6540', 'code_naf' => '68.20A']);
    // Une SCI sans salarié ni chiffre d'affaires n'entre pas dans la population.
    SireneEntreprise::query()->forceCreate(['siren' => '732829320', 'categorie_juridique' => '6540', 'code_naf' => '68.20A', 'est_employeur' => false, 'tranche_effectif' => 'NN', 'imported_at' => '2026-11-01 00:00:00']);

    lancerLeCalculDesVendeurs();
    $ligne = leVendeur('552100554');

    expect($ligne->is_patrimonial)->toBe(1)
        ->and($ligne->vendeur_score)->toBeNull()
        ->and($ligne->vendeur_level)->toBeNull()
        ->and($ligne->vendeur_confidence)->toBeNull()
        ->and(VendeurScore::query()->count())->toBe(0)
        ->and(leVendeur('732829320'))->toBeNull();
});

test('une société qui devient société de détention perd sa note', function (): void {
    $stock = unVendeur('552100554');
    lancerLeCalculDesVendeurs();
    expect(VendeurScore::query()->count())->toBe(1);

    $stock->forceFill(['categorie_juridique' => '6540'])->save();
    lancerLeCalculDesVendeurs();

    expect(leVendeur('552100554')->vendeur_score)->toBeNull()
        ->and(VendeurScore::query()->count())->toBe(0);
});

test('détail encodé malgré un caractère coupé (R53)', function (): void {
    $json = Colonnes::enJson(['secteur' => ['score' => 0, 'max' => 0, 'label' => 'Secteur', 'details' => "caf\xC3"]]);

    expect(json_decode($json, true)['secteur']['details'])->toBe("caf\u{FFFD}");
});

test('ligne recalculée quand la valorisation change', function (): void {
    unVendeur('552100554');
    uneValorisation('552100554', 1_000_000);
    lancerLeCalculDesVendeurs();
    $avant = leVendeur('552100554');

    CompanyValuation::query()->where('siren', '552100554')->update(['valuation_median' => 2_000_000, 'base' => 'comptes_anciens']);
    $sortie = lancerLeCalculDesVendeurs();
    $apres = leVendeur('552100554');

    expect((int) $avant->valuation_median)->toBe(1_000_000)
        ->and((int) $apres->valuation_median)->toBe(2_000_000)
        ->and($apres->base_valorisation)->toBe('comptes_anciens')
        ->and($apres->empreinte)->not->toBe($avant->empreinte)
        ->and($sortie)->toContain('lignes écrites : 1, retirées : 0');
});

test('une ligne dont l\'empreinte n\'a pas changé n\'est pas réécrite', function (): void {
    unVendeur('552100554');
    lancerLeCalculDesVendeurs();
    $generation = CacheKeys::generationScores();
    VendeurScore::query()->where('siren', '552100554')->toBase()->update(['calculated_at' => '2020-01-01 00:00:00']);

    $sortie = lancerLeCalculDesVendeurs();

    expect($sortie)->toContain('lignes écrites : 0, retirées : 0')
        ->and(VendeurScore::query()->firstOrFail()->calculated_at->toDateTimeString())->toBe('2020-01-01 00:00:00')
        ->and(CacheKeys::generationScores())->toBe($generation);
});

test('le temps seul recalcule une ligne : l\'ancienneté de 20 ans donne ses points', function (): void {
    unVendeur('552100554', ['date_creation' => '2006-12-04']);
    lancerLeCalculDesVendeurs();
    expect(leVendeur('552100554')->vendeur_score)->toBe(0);

    Date::setTestNow('2026-12-04 10:00:00');
    CarbonImmutable::setTestNow('2026-12-04 10:00:00');
    $sortie = lancerLeCalculDesVendeurs();

    expect(leVendeur('552100554')->vendeur_score)->toBe(7)
        ->and($sortie)->toContain('lignes écrites : 1, retirées : 0');
});

test('la ligne reprend l\'identité de l\'entreprise, à défaut celle du stock', function (): void {
    unVendeur('552100554');
    unVendeur('732829320');
    $societe = Company::factory()->create([
        'siren' => '552100554', 'creation_date' => '2015-01-01', 'name' => 'Boulangerie de la fiche', 'naf_code' => '47.24Z', 'postal_code' => '69001', 'city' => 'Lyon', 'departement' => '69',
    ]);

    lancerLeCalculDesVendeurs();
    $avecFiche = leVendeur('552100554');
    $sansFiche = leVendeur('732829320');

    expect($avecFiche->only(['raison_sociale', 'code_naf', 'code_postal', 'ville', 'departement_carte', 'company_id']))
        ->toBe(['raison_sociale' => 'Boulangerie de la fiche', 'code_naf' => '47.24Z', 'code_postal' => '69', 'ville' => 'Lyon', 'departement_carte' => '69', 'company_id' => $societe->id])
        ->and($sansFiche->only(['raison_sociale', 'code_naf', 'code_postal', 'ville', 'departement_carte', 'company_id']))
        ->toBe(['raison_sociale' => 'Boulangerie du stock', 'code_naf' => '47.11Z', 'code_postal' => '75', 'ville' => 'Paris', 'departement_carte' => '75', 'company_id' => null]);
});

test('la ligne porte la reprise, la valorisation, les annonces, la vente et la marque fragile', function (): void {
    unVendeur('552100554');
    unVendeur('732829320');
    $societe = Company::factory()->create(['siren' => '552100554', 'creation_date' => '2015-01-01']);
    OpportunityScore::query()->create(['company_id' => $societe->id, 'score' => 66, 'level' => 'good', 'confidence' => 'high', 'criteria_details' => [], 'recommendation' => 'x', 'calculated_at' => '2026-12-01 00:00:00']);
    FinancialData::query()->create(['company_id' => $societe->id, 'siren' => '552100554', 'fiscal_year' => 2025, 'fiscal_year_end' => '2025-12-31', 'revenue' => 3_000_000, 'profit' => -10_000, 'equity' => 5_000]);
    Listing::query()->create(['source' => 'jal', 'external_id' => 'a', 'siren' => '552100554', 'is_active' => true]);
    Listing::query()->create(['source' => 'greffe', 'external_id' => 'b', 'siren' => '552100554', 'is_active' => false]);
    Listing::query()->create(['source' => 'transentreprise', 'external_id' => 'c', 'siren' => '732829320', 'is_active' => true]);
    Vente::query()->create(['siren' => '552100554', 'preuve' => Vente::PRESSE, 'vendue_le' => '2023-05-01', 'reference' => 'article-1']);
    Vente::query()->create(['siren' => '552100554', 'preuve' => Vente::FONDS, 'vendue_le' => '2024-02-01', 'reference' => 'annonce-1']);

    lancerLeCalculDesVendeurs();
    $officielle = leVendeur('552100554');
    $autre = leVendeur('732829320');

    expect($officielle->only(['opportunity_score', 'opportunity_level', 'has_active_listing', 'has_official_listing', 'a_vendu_le', 'fragile', 'health_status']))
        ->toBe(['opportunity_score' => 66, 'opportunity_level' => 'good', 'has_active_listing' => 1, 'has_official_listing' => 1, 'a_vendu_le' => '2024-02-01', 'fragile' => 1, 'health_status' => 'in_difficulty'])
        // Annonce officielle (45), perte (15), chiffre d'affaires de 3 M€ (20).
        ->and($officielle->vendeur_score)->toBe(80)
        ->and($officielle->vendeur_level)->toBe('tres_probable')
        ->and($autre->only(['has_active_listing', 'has_official_listing', 'a_vendu_le', 'fragile']))->toBe(['has_active_listing' => 1, 'has_official_listing' => 0, 'a_vendu_le' => null, 'fragile' => 0])
        ->and($autre->vendeur_score)->toBe(25);
});

test('la ligne dit les signaux publiés : nombre, dernier, types et indicateurs', function (): void {
    unVendeur('552100554');
    modificationPubliee('552100554', '2025-03-01', 'Changement du siège social');
    modificationPubliee('552100554', '2025-09-01', 'Nomination d\'un nouveau gérant');
    modificationPubliee('552100554', '2025-10-01', 'Dissolution anticipée');
    // Hors des 24 mois qui précèdent le jour du calcul.
    modificationPubliee('552100554', '2024-11-01', 'Modification du capital');

    lancerLeCalculDesVendeurs();
    $ligne = leVendeur('552100554');

    expect($ligne->only(['nb_signaux', 'dernier_signal', 'types_signaux', 'signal_direction', 'signal_capital', 'signal_siege', 'en_dissolution']))
        ->toBe(['nb_signaux' => 3, 'dernier_signal' => '2025-10-01', 'types_signaux' => 'autre,direction,siege', 'signal_direction' => 1, 'signal_capital' => 0, 'signal_siege' => 1, 'en_dissolution' => 1]);
});

test('une tâche interrompue reprend à sa phase, sans relire les précédentes', function (): void {
    unVendeur('552100554');
    TacheAvancement::query()->create(['tache' => 'scores:calculer-vendeurs', 'position' => 'sortis:0']);

    lancerLeCalculDesVendeurs();
    expect(VendeurPotentiel::query()->count())->toBe(0);

    lancerLeCalculDesVendeurs();
    expect(VendeurPotentiel::query()->count())->toBe(1)
        ->and(TacheAvancement::query()->where('tache', 'scores:calculer-vendeurs')->value('position'))->toBeNull();
});

test('la tâche est hors de la chaîne de nuit', function (): void {
    expect(resolve(CalculerVendeurs::class)->chaine())->toBeNull();
});
