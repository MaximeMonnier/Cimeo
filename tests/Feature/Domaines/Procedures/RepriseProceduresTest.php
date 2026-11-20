<?php

use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Procedures\Ecriture\AnnoncesProcedures;
use App\Models\BodaccAnnouncement;
use App\Models\BodaccScan;
use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Tests\Support\BodaccPayload;

uses(RefreshDatabase::class);

const REPRISE_SIREN = '552100554';
const REPRISE_SIREN_AUTRE = '732829320';
const REPRISE_SIREN_SANS_ENTREPRISE = '443061841';

beforeEach(function (): void {
    Date::setTestNow('2026-11-20 10:00:00');
});

/**
 * Le contenu tel que l'écrivait l'ancien code : type, famille, jugement, personnes.
 *
 * @param  array<string, mixed>|null  $jugement
 */
function contenuAncien(?string $siren, ?array $jugement = null, string $famille = 'Procédures collectives'): string
{
    $personne = ['typePersonne' => 'pm', 'denomination' => 'ÉPICERIE DU PORT'];

    if ($siren !== null) {
        $personne['numeroImmatriculation'] = ['numeroIdentification' => trim(chunk_split($siren, 3, ' ')), 'codeRCS' => 'RCS'];
    }

    $jugement ??= [
        'type' => 'initial',
        'famille' => "Jugement d'ouverture",
        'nature' => "Jugement d'ouverture de liquidation judiciaire",
        'date' => '2026-05-26',
        'complementJugement' => 'Jugement prononçant la liquidation judiciaire | désignant liquidateur Maître Durand.',
    ];

    return implode(' | ', array_filter([
        'Avis initial',
        $famille,
        $jugement === [] ? null : json_encode($jugement, JSON_UNESCAPED_UNICODE),
        json_encode(['personne' => $personne], JSON_UNESCAPED_UNICODE),
    ]));
}

/**
 * Une annonce écrite par l'ancien code : colonnes du lot 4 vides, `external_id` de sa formule.
 */
function annonceAncienne(?Company $entreprise, string $contenu, string $parution = '2026-06-11'): BodaccAnnouncement
{
    return BodaccAnnouncement::query()->create([
        'company_id' => $entreprise?->id,
        'external_id' => md5('annonce'.$parution.$contenu),
        'title' => 'annonce',
        'announcement_type' => 'annonce',
        'content' => $contenu,
        'date' => $parution,
        'is_collective_procedure' => true,
        'category' => 'other',
    ]);
}

function entrepriseSansSiren(): Company
{
    return Company::factory()->create(['siren' => '']);
}

function reprendreLesAnnonces(): int
{
    return Artisan::call('procedures:reprendre-annonces');
}

test('une copie chez l\'entreprise au SIREN vide est supprimée quand l\'annonce existe chez une autre entreprise', function (): void {
    $vraie = Company::factory()->create(['siren' => REPRISE_SIREN]);
    $contenu = contenuAncien(REPRISE_SIREN);
    $gardee = annonceAncienne($vraie, $contenu);
    $copie = annonceAncienne(entrepriseSansSiren(), $contenu);

    expect(reprendreLesAnnonces())->toBe(0)
        ->and(BodaccAnnouncement::query()->find($copie->id))->toBeNull()
        ->and(BodaccAnnouncement::query()->findOrFail($gardee->id)->company_id)->toBe($vraie->id)
        ->and(Artisan::output())->toContain('copies : 1');
});

test('une annonce chez deux entreprises réelles reste chez celle de son SIREN, sinon chez la plus ancienne copie', function (): void {
    $autre = Company::factory()->create(['siren' => REPRISE_SIREN_AUTRE]);
    $sienne = Company::factory()->create(['siren' => REPRISE_SIREN]);
    $contenu = contenuAncien(REPRISE_SIREN);
    $chezLAutre = annonceAncienne($autre, $contenu);
    $chezLaSienne = annonceAncienne($sienne, $contenu);

    $troisieme = Company::factory()->create(['siren' => REPRISE_SIREN_SANS_ENTREPRISE]);
    $contenuEtranger = contenuAncien('383474814');
    $ancienne = annonceAncienne($autre, $contenuEtranger);
    $recente = annonceAncienne($troisieme, $contenuEtranger);

    expect(reprendreLesAnnonces())->toBe(0)
        ->and(BodaccAnnouncement::query()->find($chezLAutre->id))->toBeNull()
        ->and(BodaccAnnouncement::query()->findOrFail($chezLaSienne->id)->company_id)->toBe($sienne->id)
        ->and(BodaccAnnouncement::query()->find($ancienne->id))->not->toBeNull()
        ->and(BodaccAnnouncement::query()->find($recente->id))->toBeNull()
        ->and(Artisan::output())->toContain('partagees : 2');
});

test('une date de jugement en toutes lettres est convertie, une autre forme reste vide et comptée', function (): void {
    $entreprise = Company::factory()->create(['siren' => REPRISE_SIREN]);
    $enLettres = annonceAncienne($entreprise, contenuAncien(REPRISE_SIREN, ['nature' => 'Jugement de clôture pour insuffisance d\'actif', 'date' => '1er décembre 2015']), '2015-12-10');
    $illisible = annonceAncienne($entreprise, contenuAncien(REPRISE_SIREN, ['nature' => 'Jugement de clôture pour insuffisance d\'actif', 'date' => 'courant 2015']), '2015-12-11');

    expect(reprendreLesAnnonces())->toBe(0)
        ->and($enLettres->refresh()->date_jugement?->format('Y-m-d'))->toBe('2015-12-01')
        ->and($illisible->refresh()->date_jugement)->toBeNull()
        ->and(Artisan::output())->toContain('dates_non_lues : 1');
});

test('une annonce seulement chez l\'entreprise au SIREN vide est rendue à l\'entreprise de son SIREN', function (): void {
    $sienne = Company::factory()->create(['siren' => REPRISE_SIREN]);
    $annonce = annonceAncienne(entrepriseSansSiren(), contenuAncien(REPRISE_SIREN));

    expect(reprendreLesAnnonces())->toBe(0)
        ->and($annonce->refresh()->company_id)->toBe($sienne->id)
        ->and($annonce->siren)->toBe(REPRISE_SIREN)
        ->and(Rattachement::enAttente()->count())->toBe(0);
});

test('une annonce d\'un SIREN sans entreprise attend, company_id vide', function (): void {
    $annonce = annonceAncienne(entrepriseSansSiren(), contenuAncien(REPRISE_SIREN_SANS_ENTREPRISE));

    expect(reprendreLesAnnonces())->toBe(0)
        ->and($annonce->refresh()->company_id)->toBeNull()
        ->and($annonce->siren)->toBe(REPRISE_SIREN_SANS_ENTREPRISE)
        ->and(Rattachement::enAttente('procedures')->pluck('siren')->all())->toBe([REPRISE_SIREN_SANS_ENTREPRISE])
        ->and(Artisan::output())->toContain('en_attente : 1');
});

test('une annonce de l\'entreprise au SIREN vide sans SIREN lisible est supprimée et comptée', function (): void {
    $vide = entrepriseSansSiren();
    $sansSiren = annonceAncienne($vide, contenuAncien(null));
    $sirenFaux = annonceAncienne($vide, contenuAncien('552100555'));

    expect(reprendreLesAnnonces())->toBe(0)
        ->and(BodaccAnnouncement::query()->whereKey([$sansSiren->id, $sirenFaux->id])->count())->toBe(0)
        ->and(Artisan::output())->toContain('sans_siren : 2');
});

test('un doublon chez la même entreprise est retiré, le plus petit id gardé', function (): void {
    $entreprise = Company::factory()->create(['siren' => REPRISE_SIREN]);
    $contenu = contenuAncien(REPRISE_SIREN);
    $premiere = annonceAncienne($entreprise, $contenu);
    $doublon = annonceAncienne($entreprise, $contenu);

    expect(reprendreLesAnnonces())->toBe(0)
        ->and(BodaccAnnouncement::query()->pluck('id')->all())->toBe([$premiere->id])
        ->and(BodaccAnnouncement::query()->find($doublon->id))->toBeNull()
        ->and(Artisan::output())->toContain('doublons : 1');
});

test('un texte mal encodé est réparé et son external_id recalculé', function (): void {
    $entreprise = Company::factory()->create(['siren' => REPRISE_SIREN]);
    $juste = contenuAncien(REPRISE_SIREN);
    $abime = mb_convert_encoding($juste, 'UTF-8', 'ISO-8859-1');
    $annonce = annonceAncienne($entreprise, $abime);

    $libelles = 'Avis initial | Procédures collectives | ';
    $mele = $libelles.mb_convert_encoding(mb_substr($juste, mb_strlen($libelles)), 'UTF-8', 'ISO-8859-1');
    $annonceMelee = annonceAncienne($entreprise, $mele, '2026-06-12');
    $irreparable = annonceAncienne($entreprise, contenuAncien(REPRISE_SIREN, ['nature' => 'Jugement prononçant Ã  tort']), '2026-06-13');
    $nomJuste = contenuAncien(REPRISE_SIREN, ['nature' => "Président : OMAVAÏ\u{00A0}; né(e) SABRIÉ\u{00A0}» 20\u{00A0}°C"]);
    $annonceJuste = annonceAncienne($entreprise, $nomJuste, '2026-06-14');

    expect($abime)->toContain('ProcÃ©dures')
        ->and($mele)->toContain('Procédures collectives')->toContain('prononÃ§ant')
        ->and(reprendreLesAnnonces())->toBe(0)
        ->and($annonce->refresh()->content)->toBe($juste)
        ->and($annonce->external_id)->toBe(md5('annonce2026-06-11'.$juste))
        ->and($annonce->famille_avis)->toBe('collective')
        ->and($annonceMelee->refresh()->content)->toBe($juste)
        ->and($annonceMelee->nature_jugement)->toBe("Jugement d'ouverture de liquidation judiciaire")
        ->and($annonceMelee->category)->toBe('liquidation')
        ->and($irreparable->refresh()->nature_jugement)->toBe('Jugement prononçant Ã  tort')
        ->and($annonceJuste->refresh()->content)->toBe($nomJuste)
        ->and(Artisan::output())->toContain('encodage_non_repare : 1');
});

test('famille, nature, dates, complément et catégorie sont tirés du contenu', function (): void {
    $entreprise = Company::factory()->create(['siren' => REPRISE_SIREN]);
    $procedure = annonceAncienne($entreprise, contenuAncien(REPRISE_SIREN));
    $depot = annonceAncienne($entreprise, contenuAncien(REPRISE_SIREN, [], 'Dépôts des comptes'), '2026-03-01');
    $retablissement = annonceAncienne($entreprise, contenuAncien(REPRISE_SIREN, [], 'Procédures de rétablissement professionnel'), '2026-03-02');

    expect(reprendreLesAnnonces())->toBe(0);

    $procedure->refresh();

    expect($procedure->famille_avis)->toBe('collective')
        ->and($procedure->nature_jugement)->toBe("Jugement d'ouverture de liquidation judiciaire")
        ->and($procedure->date_jugement?->format('Y-m-d'))->toBe('2026-05-26')
        ->and($procedure->date?->format('Y-m-d'))->toBe('2026-06-11')
        ->and($procedure->complement_jugement)->toBe('Jugement prononçant la liquidation judiciaire | désignant liquidateur Maître Durand.')
        ->and($procedure->category)->toBe('liquidation')
        ->and($depot->refresh()->famille_avis)->toBe('dpc')
        ->and($depot->nature_jugement)->toBeNull()
        ->and($depot->category)->toBe('other')
        ->and($retablissement->refresh()->famille_avis)->toBe('retablissement_profe');
});

test('le siren d\'une annonce est celui de son entreprise', function (): void {
    $entreprise = Company::factory()->create(['siren' => REPRISE_SIREN]);
    $annonce = annonceAncienne($entreprise, contenuAncien(REPRISE_SIREN_AUTRE));

    expect(reprendreLesAnnonces())->toBe(0)
        ->and($annonce->refresh()->siren)->toBe(REPRISE_SIREN)
        ->and($annonce->company_id)->toBe($entreprise->id);
});

/**
 * Une ligne du registre de l'ancien scan : lettre du bulletin dans le numéro, JSON brut entier.
 *
 * @param  array<string, mixed>  $champs
 * @param  array<string, mixed>  $colonnes
 */
function ligneAncienneDuRegistre(array $champs, array $colonnes = []): BodaccScan
{
    return BodaccScan::factory()->create([
        'type_annonce' => 'modification',
        'annonce_id' => null,
        'numero_annonce' => 'B',
        'bodacc_raw' => ['fields' => $champs + [
            'id' => 'B202401451143',
            'numeroannonce' => 1143,
            'listepersonnes' => json_encode(['personne' => ['denomination' => 'PAQUEBOT']], JSON_UNESCAPED_UNICODE),
        ]],
    ] + $colonnes);
}

test('registre : identifiant et numéro de l\'annonce sont tirés du JSON brut', function (): void {
    $ligne = ligneAncienneDuRegistre([]);
    $sansIdentifiant = ligneAncienneDuRegistre(['id' => null], ['annonce_id' => null]);

    expect(Artisan::call('procedures:reprendre-registre'))->toBe(0)
        ->and($ligne->refresh()->annonce_id)->toBe('B202401451143')
        ->and($ligne->numero_annonce)->toBe('1143')
        ->and($sansIdentifiant->refresh()->annonce_id)->toBeNull();
});

test('registre : un nom vide est repris du JSON brut, un nom présent est gardé', function (): void {
    $vide = ligneAncienneDuRegistre([], ['raison_sociale' => '']);
    $nul = ligneAncienneDuRegistre(['id' => 'B202401451144'], ['raison_sociale' => null]);
    $present = ligneAncienneDuRegistre(['id' => 'B202401451145'], ['raison_sociale' => '[ND]']);

    expect(Artisan::call('procedures:reprendre-registre'))->toBe(0)
        ->and($vide->refresh()->raison_sociale)->toBe('PAQUEBOT')
        ->and($nul->refresh()->raison_sociale)->toBe('PAQUEBOT')
        ->and($present->refresh()->raison_sociale)->toBe('[ND]');
});

test('une entreprise healthy passe à unknown, source reprise_lot4', function (): void {
    $saine = Company::factory()->healthy()->create();
    $retiree = Company::factory()->healthy()->create();
    $retiree->delete();
    $liquidee = Company::factory()->create(['health_status' => 'liquidation']);

    expect(Artisan::call('procedures:reprendre-etats'))->toBe(0)
        ->and($saine->refresh()->health_status)->toBe('unknown')
        ->and($saine->procedure_source)->toBe('reprise_lot4')
        ->and($saine->procedure_maj_le?->toDateTimeString())->toBe('2026-11-20 10:00:00')
        ->and(Company::withTrashed()->findOrFail($retiree->id)->health_status)->toBe('unknown')
        ->and($liquidee->refresh()->health_status)->toBe('liquidation')
        ->and($liquidee->procedure_source)->toBeNull();
});

test('une relance des trois reprises ne change rien', function (): void {
    $vide = entrepriseSansSiren();
    $entreprise = Company::factory()->healthy()->create(['siren' => REPRISE_SIREN]);
    annonceAncienne($vide, contenuAncien(REPRISE_SIREN));
    annonceAncienne($vide, contenuAncien(REPRISE_SIREN_SANS_ENTREPRISE), '2026-06-12');
    annonceAncienne($entreprise, mb_convert_encoding(contenuAncien(REPRISE_SIREN), 'UTF-8', 'ISO-8859-1'), '2026-06-13');
    ligneAncienneDuRegistre([], ['raison_sociale' => '']);
    // Une annonce écrite par le nouveau code se relit à l'identique : même external_id, mêmes colonnes.
    AnnoncesProcedures::ecrire(BodaccPayload::champsProcedure(['registre' => REPRISE_SIREN]));
    $duNouveauCode = BodaccAnnouncement::query()->whereNotNull('annonce_id')->sole()->getAttributes();

    $toutes = ['procedures:reprendre-annonces', 'procedures:reprendre-registre', 'procedures:reprendre-etats'];
    $etat = fn (): array => [
        BodaccAnnouncement::query()->orderBy('id')->get()->map->only(['id', 'company_id', 'siren', 'external_id', 'content', 'famille_avis', 'updated_at'])->all(),
        BodaccScan::query()->orderBy('id')->get()->map->only(['id', 'annonce_id', 'numero_annonce', 'raison_sociale', 'updated_at'])->all(),
        Company::withTrashed()->orderBy('id')->get()->map->only(['id', 'health_status', 'procedure_maj_le'])->all(),
        Rattachement::enAttente()->count(),
    ];

    foreach ($toutes as $tache) {
        expect(Artisan::call($tache))->toBe(0);
    }

    $apresLaPremiere = $etat();
    Date::setTestNow('2026-11-21 10:00:00');

    foreach ($toutes as $tache) {
        expect(Artisan::call($tache))->toBe(0)
            ->and(Artisan::output())->toContain('traités : 0');
    }

    expect($etat())->toEqual($apresLaPremiere)
        ->and(BodaccAnnouncement::query()->whereNotNull('annonce_id')->sole()->getAttributes())->toEqual($duNouveauCode);
});
