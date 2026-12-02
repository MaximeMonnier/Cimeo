<?php

use App\Domaines\Procedures\Regles\Etat;
use App\Domaines\Procedures\Regles\MiseEnVenteJudiciaire;
use App\Models\BodaccAnnouncement;
use Illuminate\Support\Facades\Date;

function jugementDeVente(string $date, ?string $complement, ?string $nature = "Jugement d'ouverture de liquidation judiciaire"): BodaccAnnouncement
{
    return BodaccAnnouncement::factory()->collective()->make([
        'company_id' => null,
        'date' => $date,
        'nature_jugement' => $nature,
        'complement_jugement' => $complement,
    ]);
}

function liquidationEnCoursDepuis(string $date): Etat
{
    return new Etat(Etat::EN_COURS, Etat::LIQUIDATION, Date::parse($date));
}

/**
 * @param  list<BodaccAnnouncement>  $annonces
 * @return array{?string, ?string} maintien, offres
 */
function datesDeVente(array $annonces, Etat $etat): array
{
    $lu = MiseEnVenteJudiciaire::lire($annonces, $etat);

    return [$lu['maintien_jusqu_au']?->toDateString(), $lu['offres_avant_le']?->toDateString()];
}

test('le maintien de l\'activité et la date limite des offres se lisent en lettres comme en chiffres', function (string $complement, array $attendu): void {
    expect(datesDeVente([jugementDeVente('2026-03-10', $complement)], liquidationEnCoursDepuis('2026-03-10')))->toBe($attendu);
})->with([
    'maintien en lettres' => ["Liquidateur : SELARL ESSAI, 1 Rue de l'Exemple 78000 Versailles.Autorise le maintien de l'activité jusqu'au 30 juin 2026 inclus", ['2026-06-30', null]],
    'maintient l\'activité' => ["Dit que le jugement met fin à la période d'observation, maintient l'activité de Jean EXEMPLE jusqu'au 7 juin 2026.", ['2026-06-07', null]],
    'maintien de son activité' => ["Autorise le maintien de son activité jusqu'au 30 juin 2026 inclus", ['2026-06-30', null]],
    'maintien d\'activité et mois sans accent' => ["Prononce la liquidation judiciaire avec maintien d'activité jusqu'au 3 aout 2026. Date limite de dépôt des offres : 15 decembre 2026.", ['2026-08-03', '2026-12-15']],
    'offres en chiffres' => ["Liquidateur : Maître EXEMPLE, 8 avenue de l'Essai 30000 Nîmes et fixant la Date Limite de Dépôt des Offres au 23/11/2026.", [null, '2026-11-23']],
    'apostrophe typographique et premier du mois' => ['Prononçant la liquidation judiciaire maintenant l’activité jusqu’au 25 février 2025 et fixant la date limite de dépôt des offres au 1er décembre 2024 à 17h00.', ['2025-02-25', '2024-12-01']],
    'date limite précédée d\'un intitulé' => ['Date limite de dépôt des offres de reprise auprès de : le 13 mai 2022 à 18.00.', [null, '2022-05-13']],
    'date avant la mention' => ["Fixe au 15 juin 2022 la date limite pour le dépôt des offres en vue d'une cession, renvoie à l'audience du 4 juillet 2022.", [null, '2022-06-15']],
    'délai maximal et jour de la semaine' => ["Autorise le maintien de l'activité jusqu'au 1e août 2026. Fixe le délai maximal de dépôt des offres de reprise au jeudi 23 avril 2026 à 17h en l'étude de la SELARL ESSAI.", ['2026-08-01', '2026-04-23']],
    'année sur deux chiffres' => ["Fixé le délai maximal de dépôt des offres de reprises au jeudi 19/11/26 à 17h en l'étude de la SELARL EXEMPLE.", [null, '2026-11-19']],
    'date de dépôt fixée avant' => ['FIXE au 29 septembre 2022, 18 heures, la date de dépôt des offres de reprise de l\'exploitation.', [null, '2022-09-29']],
]);

test('une mention sans date lisible laisse la valeur vide', function (string $complement): void {
    expect(datesDeVente([jugementDeVente('2026-03-10', $complement)], liquidationEnCoursDepuis('2026-03-10')))->toBe([null, null]);
})->with([
    'jour sans année' => ["Autorise la poursuite d'activité, le maintien de l'activité jusqu'au 12 décembre inclus. Date limite de dépôt des offres : 31/02/2023."],
    'jour hors du mois' => ["Autorise le maintien de l'activité jusqu'au 31 avril 2026."],
    'date hors du texte de la mention' => ["Autorise le maintien de l'activité, 22 janvier 2023"],
    'maintien de la période d\'observation' => ["Décidant le maintien de la période d'observation jusqu'au 9 juillet 2026 et la poursuite d'activité."],
]);

test('la plus récente mention de la procédure en cours l\'emporte, même illisible, et une annonce antérieure ne compte pas', function (): void {
    $annonces = [
        jugementDeVente('2022-01-10', "Autorise le maintien de l'activité jusqu'au 31 mars 2022. Date limite de dépôt des offres : 01/03/2022."),
        jugementDeVente('2026-03-10', "Autorise le maintien de l'activité jusqu'au 31 juillet 2026."),
        jugementDeVente('2026-05-02', "Prolonge le maintien de l'activité jusqu'au 31 août 2026."),
    ];

    expect(datesDeVente($annonces, liquidationEnCoursDepuis('2026-03-10')))->toBe(['2026-08-31', null]);

    $annonces[] = jugementDeVente('2026-06-20', "Prolonge le maintien de l'activité jusqu'au 15 septembre inclus.");

    expect(datesDeVente($annonces, liquidationEnCoursDepuis('2026-03-10')))->toBe([null, null]);
});

test('sans jugement qui fixe l\'état, toutes les annonces de la procédure comptent', function (): void {
    $annonces = [
        jugementDeVente('2026-03-10', "Autorise le maintien de l'activité jusqu'au 31 juillet 2026.", 'Avis de dépôt de l\'état des créances'),
        jugementDeVente('2026-05-02', 'Les créances sont à déclarer auprès du mandataire.', 'Avis de dépôt de l\'état des créances'),
    ];

    expect(datesDeVente($annonces, new Etat(Etat::EN_COURS, Etat::INCONNU, Date::parse('2026-05-02'))))->toBe(['2026-07-31', null]);
});

test('hors procédure en cours, rien ne se lit', function (Etat $etat): void {
    $annonce = jugementDeVente('2026-03-10', "Autorise le maintien de l'activité jusqu'au 30 juin 2026. Date limite de dépôt des offres : 01/06/2026.");

    expect(datesDeVente([$annonce], $etat))->toBe([null, null]);
})->with([
    'sous plan' => fn (): Etat => new Etat(Etat::SOUS_PLAN, Etat::REDRESSEMENT, Date::parse('2026-03-10')),
    'close' => fn (): Etat => new Etat(Etat::CLOSE, null, null),
    'sans procédure' => fn (): Etat => Etat::vide(),
]);
