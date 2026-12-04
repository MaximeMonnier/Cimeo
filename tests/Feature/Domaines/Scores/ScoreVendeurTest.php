<?php

use App\Domaines\Scores\Regles\EntrepriseALaDate;
use App\Domaines\Scores\Regles\NoteVendeur;
use App\Domaines\Scores\Regles\ScoreVendeur;

/*
 * Le barème du score vendeur, tel que l'ADR-016 le fixe (#572) : des points par signal, additionnés,
 * un signal sans donnée à 0 point, une confiance qui dit la part des points connus.
 */

/**
 * Une entreprise sans aucun signal, dont chaque donnée est connue.
 *
 * @param  array<string, mixed>  $remplace
 */
function entrepriseDuBareme(array $remplace = []): EntrepriseALaDate
{
    return new EntrepriseALaDate(...$remplace + [
        'siren' => '552100554', 'enActivite' => true, 'procedureEtat' => null, 'procedureType' => null,
        'societeDeDetention' => false, 'tranche' => '12', 'baisseDEffectif' => false, 'chiffreAffaires' => 500_000,
        'resultat' => 10_000, 'age' => 45, 'changementsDeDirection' => 0, 'retardDeDepotEnMois' => 0,
        'anciennete' => 5, 'famille' => 'commerce_distribution', 'dissolutionAmiable' => false,
        'changementDeCapital' => false, 'changementDeSiege' => false, 'ventes' => [],
    ]);
}

/**
 * @param  array<string, mixed>  $remplace
 */
function noteDuBareme(array $remplace = [], ?string $annonce = null): NoteVendeur
{
    return ScoreVendeur::noter(entrepriseDuBareme($remplace), $annonce);
}

test('chaque signal du barème donne ses points', function (array $remplace, int $points): void {
    expect(noteDuBareme($remplace)->score)->toBe($points);
})->with([
    'changement de capital' => [['changementDeCapital' => true], 27],
    'deux changements de dirigeant' => [['changementsDeDirection' => 2], 23],
    'trois changements de dirigeant' => [['changementsDeDirection' => 3], 23],
    'un changement de dirigeant' => [['changementsDeDirection' => 1], 9],
    'aucun changement de dirigeant' => [['changementsDeDirection' => 0], 0],
    'chiffre d\'affaires de 2 M€' => [['chiffreAffaires' => 2_000_000], 20],
    'chiffre d\'affaires sous 2 M€' => [['chiffreAffaires' => 1_999_999], 0],
    'perte' => [['resultat' => -1], 15],
    'bénéfice' => [['resultat' => 0], 0],
    'changement de siège' => [['changementDeSiege' => true], 8],
    'vingt ans d\'ancienneté' => [['anciennete' => 20], 7],
    'dix-neuf ans d\'ancienneté' => [['anciennete' => 19], 0],
]);

test('les points s\'additionnent et le barème totalise 100', function (): void {
    $tout = ['changementDeCapital' => true, 'changementsDeDirection' => 2, 'chiffreAffaires' => 3_000_000, 'resultat' => -5, 'changementDeSiege' => true, 'anciennete' => 25];

    expect(noteDuBareme($tout)->score)->toBe(100)
        ->and(noteDuBareme(['changementDeCapital' => true, 'changementDeSiege' => true])->score)->toBe(35);
});

test('un signal sorti du barème est lu et montré sans donner de point', function (): void {
    $note = noteDuBareme([
        'age' => 64, 'famille' => 'industrie', 'retardDeDepotEnMois' => 30, 'dissolutionAmiable' => true, 'tranche' => '12',
    ]);

    expect($note->score)->toBe(0)
        ->and($note->details['age_dirigeant'])->toBe(['score' => 0, 'max' => 0, 'label' => 'Âge du dirigeant principal', 'details' => '64 ans'])
        ->and($note->details['secteur']['details'])->toBe('industrie')
        ->and($note->details['retard_de_depot']['details'])->toBe('30 mois')
        ->and($note->details['dissolution_amiable']['details'])->toBe('oui')
        ->and($note->details['effectif']['details'])->not->toBe('inconnu');
});

test('un signal sans donnée vaut inconnu : zéro point, sans être compté comme absent', function (): void {
    $note = noteDuBareme(['chiffreAffaires' => null, 'resultat' => null, 'anciennete' => null, 'age' => null, 'famille' => null, 'retardDeDepotEnMois' => null, 'tranche' => null]);

    expect($note->score)->toBe(0)
        ->and($note->details['chiffre_d_affaires']['details'])->toBe('inconnu')
        ->and($note->details['resultat']['details'])->toBe('inconnu')
        ->and($note->details['anciennete']['details'])->toBe('inconnu')
        ->and($note->details['age_dirigeant']['details'])->toBe('inconnu')
        ->and($note->details['secteur']['details'])->toBe('inconnu')
        ->and($note->details['effectif']['details'])->toBe('inconnu');
});

test('la confiance dit la part des 100 points dont le signal est connu', function (array $remplace, string $confiance): void {
    expect(noteDuBareme($remplace)->confiance)->toBe($confiance);
})->with([
    'tout connu' => [[], 'high'],
    'ancienneté inconnue : 93' => [['anciennete' => null], 'medium'],
    'chiffre d\'affaires inconnu : 80' => [['chiffreAffaires' => null], 'medium'],
    'chiffre d\'affaires et résultat inconnus : 65' => [['chiffreAffaires' => null, 'resultat' => null], 'medium'],
    'ces trois-là inconnus : 58' => [['chiffreAffaires' => null, 'resultat' => null, 'anciennete' => null], 'low'],
]);

test('les niveaux changent aux bornes du barème', function (int $points, string $niveau): void {
    expect(ScoreVendeur::niveau($points))->toBe($niveau);
})->with([
    [100, 'tres_probable'], [45, 'tres_probable'], [44, 'probable'], [25, 'probable'],
    [24, 'possible'], [10, 'possible'], [9, 'faible'], [0, 'faible'],
]);

test('le changement de capital et un autre signal fort, ou trois signaux, font un vendeur très probable', function (): void {
    $capitalEtDirection = noteDuBareme(['changementDeCapital' => true, 'changementsDeDirection' => 1]);
    $troisSignaux = noteDuBareme(['changementsDeDirection' => 2, 'chiffreAffaires' => 2_500_000, 'resultat' => -1]);

    expect($capitalEtDirection->niveau)->toBe('probable')
        ->and(noteDuBareme(['changementDeCapital' => true, 'changementsDeDirection' => 2])->niveau)->toBe('tres_probable')
        ->and($troisSignaux->niveau)->toBe('tres_probable');
});

test('une annonce de mise en vente ajoute son bonus, la note plafonne à 100', function (): void {
    expect(noteDuBareme([], ScoreVendeur::ANNONCE_OFFICIELLE)->score)->toBe(45)
        ->and(noteDuBareme([], ScoreVendeur::ANNONCE_AUTRE)->score)->toBe(25)
        ->and(noteDuBareme(['changementDeCapital' => true], ScoreVendeur::ANNONCE_OFFICIELLE)->score)->toBe(72)
        ->and(noteDuBareme(['changementDeCapital' => true, 'changementsDeDirection' => 2, 'chiffreAffaires' => 3_000_000], ScoreVendeur::ANNONCE_OFFICIELLE)->score)->toBe(100)
        ->and(noteDuBareme([], ScoreVendeur::ANNONCE_OFFICIELLE)->details['annonce']['details'])->toBe('officielle');
});

test('l\'annonce est officielle dès qu\'une annonce active vient du JAL ou du greffe', function (array $sources, ?string $annonce): void {
    expect(ScoreVendeur::annonce($sources))->toBe($annonce);
})->with([
    'aucune' => [[], null],
    'jal' => [['jal'], 'officielle'],
    'greffe' => [['greffe'], 'officielle'],
    'une autre source' => [['bodacc'], 'autre'],
    'une autre puis le greffe' => [['transentreprise', 'greffe'], 'officielle'],
]);

test('chaque source officielle est une source d\'annonce réellement collectée', function (): void {
    // Lue chez la commande qui écrit `listings.source` : une source disparue ne lèverait rien, le bonus officiel tomberait en silence.
    preg_match('/\$validSources\s*=\s*\[(.*?)\]/s', (string) file_get_contents(base_path('app/Console/Commands/ScrapeListingsCommand.php')), $liste);
    preg_match_all('/\'([a-z_]+)\'/', $liste[1] ?? '', $sources);

    expect($sources[1])->not->toBeEmpty()
        ->and(array_diff(ScoreVendeur::SOURCES_OFFICIELLES, $sources[1]))->toBe([]);
});

test('la note donne une recommandation par niveau', function (): void {
    $recommandations = array_map(
        fn (array $remplace): string => noteDuBareme($remplace)->recommandation,
        [['changementDeCapital' => true, 'changementsDeDirection' => 2], ['changementDeCapital' => true], ['changementDeSiege' => true, 'anciennete' => 30, 'changementsDeDirection' => 1], []],
    );

    expect(array_unique($recommandations))->toHaveCount(4);
});
