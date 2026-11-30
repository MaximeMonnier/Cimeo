<?php

use App\Domaines\Dirigeants\Ecriture\EcritureDirigeants;
use App\Domaines\Dirigeants\Regles\FicheRne;
use App\Models\BodaccScan;
use App\Models\CompanyOfficer;
use App\Models\RneEntreprise;
use App\Models\TacheAvancement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\RnePayload;

/**
 * Registre des annonces : le dirigeant principal et le capital du RNE, sans appel (ADR-015).
 */
uses(RefreshDatabase::class);

const TACHE_REGISTRE = 'dirigeants:completer-registre';
const SIREN_REGISTRE_UN = '100000009';
const SIREN_REGISTRE_DEUX = '100000017';

beforeEach(function (): void {
    Date::setTestNow('2026-11-29 10:00:00');
});

/**
 * La fiche s'écrit une heure avant l'instant du test, où la tâche passe : une écriture de la même
 * seconde que le début du passage précédent serait relue (la position est reprise en `>=`).
 *
 * @param  list<array<string, mixed>>  $pouvoirs
 * @param  array<string, mixed>  $description
 */
function ecrireFicheDuRegistre(string $siren, array $pouvoirs, array $description = []): void
{
    EcritureDirigeants::ecrire($siren, FicheRne::depuis(RnePayload::fiche($pouvoirs, $description)), Date::now()->subHour());
}

function ligneDuRegistre(string $siren, array $attributs = []): BodaccScan
{
    return BodaccScan::factory()->create($attributs + [
        'siren' => $siren,
        'nom_dirigeant' => 'Ancien Dirigeant',
        'fonction_dirigeant' => 'Dirigeant',
        'date_naissance_dirigeant' => '1950-01',
        'capital_social' => 1,
        'inpi_enriched_at' => null,
    ]);
}

test('le dirigeant principal, sa fonction juste, sa naissance et le capital sont écrits sur toutes les lignes du SIREN', function (): void {
    $premiere = ligneDuRegistre(SIREN_REGISTRE_UN);
    $seconde = ligneDuRegistre(SIREN_REGISTRE_UN, ['annonce_id' => 'B2']);
    $autre = ligneDuRegistre(SIREN_REGISTRE_DEUX);
    ecrireFicheDuRegistre(SIREN_REGISTRE_UN, [
        RnePayload::pouvoir('Martin', ['Luc'], '65', '1970-02'),
        RnePayload::pouvoir('Dupont', ['Jean'], '73', '1965-04', ['dateEffet' => '2018-03-12']),
    ], ['montantCapital' => 25000]);

    expect(Artisan::call(TACHE_REGISTRE))->toBe(0);

    foreach ([$premiere, $seconde] as $ligne) {
        $ligne->refresh();

        expect($ligne->nom_dirigeant)->toBe('Jean Dupont')
            ->and($ligne->fonction_dirigeant)->toBe('Président de SAS')
            ->and($ligne->date_naissance_dirigeant)->toBe('1965-04')
            ->and($ligne->capital_social)->toBe(25000)
            ->and($ligne->inpi_enriched_at)->toBe('2026-11-29 10:00:00');
    }

    expect($autre->refresh()->nom_dirigeant)->toBe('Ancien Dirigeant')
        ->and($autre->inpi_enriched_at)->toBeNull()
        ->and(Artisan::all()[TACHE_REGISTRE]->bilan()->traites)->toBe(2);
});

test('le liquidateur n\'est jamais écrit comme dirigeant : sans dirigeant principal, les colonnes sont vides', function (): void {
    $ligne = ligneDuRegistre(SIREN_REGISTRE_UN);
    ecrireFicheDuRegistre(SIREN_REGISTRE_UN, [RnePayload::pouvoir('Liquidateur', ['Max'], '40', '1960-01')]);

    Artisan::call(TACHE_REGISTRE);

    $ligne->refresh();

    expect($ligne->nom_dirigeant)->toBeNull()
        ->and($ligne->fonction_dirigeant)->toBeNull()
        ->and($ligne->date_naissance_dirigeant)->toBeNull()
        ->and($ligne->inpi_enriched_at)->not->toBeNull();
});

test('un mandat fermé n\'est pas le dirigeant : le suivant le devient', function (): void {
    $ligne = ligneDuRegistre(SIREN_REGISTRE_UN);
    ecrireFicheDuRegistre(SIREN_REGISTRE_UN, [
        RnePayload::pouvoir('Dupont', ['Jean'], '73', '1965-04', ['dateEffet' => '2010-01-01']),
        RnePayload::pouvoir('Martin', ['Luc'], '30', '1970-02', ['dateEffet' => '2020-01-01']),
    ]);
    ecrireFicheDuRegistre(SIREN_REGISTRE_UN, [RnePayload::pouvoir('Martin', ['Luc'], '30', '1970-02', ['dateEffet' => '2020-01-01'])]);

    Artisan::call(TACHE_REGISTRE);

    expect($ligne->refresh()->nom_dirigeant)->toBe('Luc Martin')
        ->and($ligne->fonction_dirigeant)->toBe('Gérant');
});

test('un capital à 0 s\'écrit vide au registre', function (): void {
    $ligne = ligneDuRegistre(SIREN_REGISTRE_UN);
    ecrireFicheDuRegistre(SIREN_REGISTRE_UN, [RnePayload::pouvoir('Dupont', ['Jean'], '30')], ['montantCapital' => 0]);

    Artisan::call(TACHE_REGISTRE);

    expect($ligne->refresh()->capital_social)->toBeNull();
});

test('les colonnes INPI qu\'elle ne possède plus ne sont pas écrites', function (): void {
    $ligne = ligneDuRegistre(SIREN_REGISTRE_UN, ['inpi_raw' => '{"ancien": true}', 'devise_capital' => 'USD', 'nb_representants' => 7]);
    ecrireFicheDuRegistre(SIREN_REGISTRE_UN, [RnePayload::pouvoir('Dupont', ['Jean'], '30')]);

    Artisan::call(TACHE_REGISTRE);

    $ligne->refresh();

    expect(json_decode((string) DB::table('bodacc_scan')->where('id', $ligne->id)->value('inpi_raw'), true))->toBe(['ancien' => true])
        ->and(DB::table('bodacc_scan')->where('id', $ligne->id)->value('devise_capital'))->toBe('USD')
        ->and(DB::table('bodacc_scan')->where('id', $ligne->id)->value('nb_representants'))->toBe(7);
});

test('seuls les SIREN changés depuis le dernier passage sont réécrits, la position est le début du passage', function (): void {
    $premiere = ligneDuRegistre(SIREN_REGISTRE_UN);
    $seconde = ligneDuRegistre(SIREN_REGISTRE_DEUX);
    ecrireFicheDuRegistre(SIREN_REGISTRE_UN, [RnePayload::pouvoir('Dupont', ['Jean'], '30')]);
    ecrireFicheDuRegistre(SIREN_REGISTRE_DEUX, [RnePayload::pouvoir('Martin', ['Luc'], '30')]);

    Artisan::call(TACHE_REGISTRE);

    expect(TacheAvancement::query()->where('tache', TACHE_REGISTRE)->value('position'))->toBe('2026-11-29 10:00:00');

    // Les deux lignes retrouvent une valeur d'avant ; un seul SIREN change ensuite.
    BodaccScan::query()->update(['nom_dirigeant' => 'Reste']);
    Date::setTestNow('2026-11-30 10:00:00');
    ecrireFicheDuRegistre(SIREN_REGISTRE_UN, [RnePayload::pouvoir('Durand', ['Eve'], '30')]);

    expect(Artisan::call(TACHE_REGISTRE))->toBe(0)
        ->and($premiere->refresh()->nom_dirigeant)->toBe('Eve Durand')
        ->and($seconde->refresh()->nom_dirigeant)->toBe('Reste')
        ->and(TacheAvancement::query()->where('tache', TACHE_REGISTRE)->value('position'))->toBe('2026-11-30 10:00:00');
});

test('une fiche datée juste avant le début du passage précédent, mais validée pendant, est rendue au passage suivant', function (): void {
    $ligne = ligneDuRegistre(SIREN_REGISTRE_UN);
    TacheAvancement::query()->create(['tache' => TACHE_REGISTRE, 'position' => '2026-11-29 10:00:00']);
    // Une tâche du RNE a pris son instant à 09:58, avant le passage de 10:00, et n'a validé qu'après lui.
    EcritureDirigeants::ecrire(SIREN_REGISTRE_UN, FicheRne::depuis(RnePayload::fiche([RnePayload::pouvoir('Dupont', ['Jean'], '30')])), Date::parse('2026-11-29 09:58:00'));
    Date::setTestNow('2026-11-30 10:00:00');

    Artisan::call(TACHE_REGISTRE);

    expect($ligne->refresh()->nom_dirigeant)->toBe('Jean Dupont');
});

test('les dates que lit la fenêtre du registre sont indexées', function (): void {
    expect(Schema::hasIndex('company_officers', ['dirigeants_maj_le']))->toBeTrue()
        ->and(Schema::hasIndex('rne_entreprises', ['rne_maj_le']))->toBeTrue();
});

test('un capital qui change seul réécrit le registre', function (): void {
    $ligne = ligneDuRegistre(SIREN_REGISTRE_UN);
    ecrireFicheDuRegistre(SIREN_REGISTRE_UN, [RnePayload::pouvoir('Dupont', ['Jean'], '30')], ['montantCapital' => 1000]);
    Artisan::call(TACHE_REGISTRE);

    Date::setTestNow('2026-11-30 10:00:00');
    CompanyOfficer::query()->update(['dirigeants_maj_le' => '2026-11-29 09:00:00']);
    RneEntreprise::query()->update(['capital' => 9000, 'rne_maj_le' => Date::now()]);

    Artisan::call(TACHE_REGISTRE);

    expect($ligne->refresh()->capital_social)->toBe(9000);
});

test('relancée sans changement, elle ne réécrit rien', function (): void {
    ligneDuRegistre(SIREN_REGISTRE_UN);
    ecrireFicheDuRegistre(SIREN_REGISTRE_UN, [RnePayload::pouvoir('Dupont', ['Jean'], '30')]);
    Artisan::call(TACHE_REGISTRE);

    Date::setTestNow('2026-11-30 10:00:00');

    expect(Artisan::call(TACHE_REGISTRE))->toBe(0)
        ->and(Artisan::all()[TACHE_REGISTRE]->bilan()->traites)->toBe(0);
});

test('un mandat d\'une autre source que le RNE n\'est pas relu tant que le RNE n\'a rien écrit', function (): void {
    $ligne = ligneDuRegistre(SIREN_REGISTRE_UN);
    CompanyOfficer::factory()->create(['siren' => SIREN_REGISTRE_UN, 'source' => 'pappers', 'dirigeants_maj_le' => null]);

    Artisan::call(TACHE_REGISTRE);

    expect($ligne->refresh()->nom_dirigeant)->toBe('Ancien Dirigeant');
});

test('la tâche déclare la chaîne dirigeants-comptes', function (): void {
    expect(Artisan::all()[TACHE_REGISTRE]->chaine())->toBe('dirigeants-comptes')
        ->and(Artisan::all()[TACHE_REGISTRE]->apres())->toBe([]);
});

test('un SIREN complété seulement par la Recherche d\'entreprises n\'écrit rien au registre', function (): void {
    $ligne = ligneDuRegistre(SIREN_REGISTRE_UN);
    CompanyOfficer::factory()->create([
        'siren' => SIREN_REGISTRE_UN, 'name' => 'Jean Complément', 'role_code' => '30', 'type' => 'pp', 'is_active' => true,
        'source' => 'recherche_entreprises', 'dirigeants_source' => 'recherche_entreprises', 'dirigeants_maj_le' => '2026-11-29 09:00:00',
    ]);

    Artisan::call(TACHE_REGISTRE);

    expect($ligne->refresh()->nom_dirigeant)->toBe('Ancien Dirigeant')
        ->and($ligne->capital_social)->toBe(1)
        ->and($ligne->inpi_enriched_at)->toBeNull();
});

test('un mandat du complément ne passe pas devant celui du RNE', function (): void {
    $ligne = ligneDuRegistre(SIREN_REGISTRE_UN);
    ecrireFicheDuRegistre(SIREN_REGISTRE_UN, [RnePayload::pouvoir('Dupont', ['Jean'], '30', '1965-04')]);
    CompanyOfficer::factory()->create([
        'siren' => SIREN_REGISTRE_UN, 'name' => 'Eve Complément', 'role_code' => '73', 'type' => 'pp', 'is_active' => true,
        'source' => 'recherche_entreprises', 'dirigeants_source' => 'recherche_entreprises', 'dirigeants_maj_le' => '2026-11-29 09:00:00',
    ]);

    Artisan::call(TACHE_REGISTRE);

    expect($ligne->refresh()->nom_dirigeant)->toBe('Jean Dupont');
});
