<?php

use App\Domaines\Procedures\Regles\Effet;
use App\Domaines\Procedures\Regles\Etat;
use App\Domaines\Procedures\Regles\NatureJugement;

test('une nature donne son effet', function (string $nature, string $sorte, ?string $type): void {
    expect(NatureJugement::effet($nature, 'Ouvre la procédure de redressement'))->toEqual(new Effet($sorte, $type));
})->with([
    ["Jugement d'ouverture d'une procédure de sauvegarde", Effet::OUVERTURE, Etat::SAUVEGARDE],
    ["Jugement d'ouverture d'une procédure de sauvegarde accélérée", Effet::OUVERTURE, Etat::SAUVEGARDE],
    ["Jugement d'ouverture d'une procédure de sauvegarde financière accélérée", Effet::OUVERTURE, Etat::SAUVEGARDE],
    ["Jugement d'ouverture d'une procédure de traitement de sortie de crise", Effet::OUVERTURE, Etat::SAUVEGARDE],
    ["Jugement d'ouverture d'une procédure de redressement judiciaire", Effet::OUVERTURE, Etat::REDRESSEMENT],
    ["Jugement d'ouverture de liquidation judiciaire", Effet::OUVERTURE, Etat::LIQUIDATION],
    ["Jugement d'extension d'une procédure de sauvegarde", Effet::OUVERTURE, Etat::SAUVEGARDE],
    ["Jugement d'extension d'une procédure de sauvegarde financière accélérée", Effet::OUVERTURE, Etat::SAUVEGARDE],
    ["Jugement d'extension d'une procédure de redressement judiciaire", Effet::OUVERTURE, Etat::REDRESSEMENT],
    ["Jugement d'extension de liquidation judiciaire", Effet::OUVERTURE, Etat::LIQUIDATION],
    ['Jugement de reprise de la procédure de liquidation judiciaire', Effet::OUVERTURE, Etat::LIQUIDATION],
    ['Jugement mettant fin à la procédure de traitement de sortie de crise et ouvrant une procédure de redressement judiciaire', Effet::OUVERTURE, Etat::REDRESSEMENT],
    ['Jugement mettant fin à la procédure de traitement de sortie de crise et ouvrant une procédure de liquidation judiciaire', Effet::OUVERTURE, Etat::LIQUIDATION],
    ['Jugement de conversion en liquidation judiciaire', Effet::CONVERSION, Etat::LIQUIDATION],
    ['Jugement de conversion en liquidation judiciaire de la procédure de sauvegarde', Effet::CONVERSION, Etat::LIQUIDATION],
    ['Jugement de conversion en redressement judiciaire de la procédure de sauvegarde', Effet::CONVERSION, Etat::REDRESSEMENT],
    ['Jugement prononçant la résolution du plan de redressement et la liquidation judiciaire', Effet::RESOLUTION, Etat::LIQUIDATION],
    ['Jugement prononçant la résolution du plan de sauvegarde et la liquidation judiciaire', Effet::RESOLUTION, Etat::LIQUIDATION],
    ['Jugement prononçant la résolution du plan de cession et la liquidation judiciaire', Effet::RESOLUTION, Etat::LIQUIDATION],
    ['Jugement prononçant la résolution du plan de traitement de sortie de crise et la liquidation judiciaire', Effet::RESOLUTION, Etat::LIQUIDATION],
    ['Jugement prononçant la résolution du plan de sauvegarde et le redressement judiciaire', Effet::RESOLUTION, Etat::REDRESSEMENT],
    ['Jugement prononçant la résolution du plan de redressement', Effet::RESOLUTION, Etat::REDRESSEMENT],
    ['Jugement prononçant la résolution du plan de sauvegarde', Effet::RESOLUTION, Etat::SAUVEGARDE],
    ['Jugement de plan de redressement', Effet::PLAN, null],
    ['Jugement de plan de traitement de sortie de crise', Effet::PLAN, null],
    ['Jugement arrêtant le plan de sauvegarde', Effet::PLAN, null],
    ['Jugement arrêtant le plan de sauvegarde accélérée', Effet::PLAN, null],
    ['Jugement arrêtant le plan de sauvegarde financière accélérée', Effet::PLAN, null],
    ['Jugement modifiant le plan de redressement', Effet::PLAN, null],
    ['Jugement modifiant le plan de sauvegarde', Effet::PLAN, null],
    ['Jugement modifiant le plan de continuation', Effet::PLAN, null],
    ['Jugement modifiant le plan de traitement de sortie de crise', Effet::PLAN, null],
    ["Jugement de clôture pour insuffisance d'actif", Effet::FIN, null],
    ["Jugement de clôture pour insuffisance d'actif et autorisant la reprise des poursuites individuelles", Effet::FIN, null],
    ['Jugement de clôture pour extinction du passif', Effet::FIN, null],
    ['Jugement de clôture de la procédure de sauvegarde', Effet::FIN, null],
    ['Autre jugement de clôture', Effet::FIN, null],
    ['Jugement mettant fin à la procédure de redressement judiciaire', Effet::FIN, null],
    ['Jugement mettant fin à la procédure de sauvegarde', Effet::FIN, null],
    ["Rétractation de jugement d'ouverture sur tierce opposition", Effet::FIN, null],
    ['Rétractation de prononcé de liquidation judiciaire sur tierce opposition', Effet::RETRACTATION, null],
    ['Rétractation de prononcé de redressement judiciaire sur tierce opposition', Effet::RETRACTATION, null],
    ['Autre rétractation sur tierce opposition', Effet::RETRACTATION, null],
]);

test('une nature générique se lit au début du complément', function (string $nature, string $complement, string $sorte, ?string $type): void {
    expect(NatureJugement::effet($nature, $complement))->toEqual(new Effet($sorte, $type));
})->with([
    ['Autre jugement et ordonnance', 'Ouvre la procédure de redressement - Mandataire', Effet::OUVERTURE, Etat::REDRESSEMENT],
    ['Autres jugements et ordonnances', 'jugement d’ouverture de redressement judiciaire', Effet::OUVERTURE, Etat::REDRESSEMENT],
    ['Autre jugement prononçant', 'Ouvre la procédure de sauvegarde - Administrateur', Effet::OUVERTURE, Etat::SAUVEGARDE],
    ["Autre jugement d'ouverture", 'Prononce la liquidation judiciaire simplifiée', Effet::OUVERTURE, Etat::LIQUIDATION],
    ['Autre jugement et ordonnance', 'Ouvre les opérations de la liquidation judiciaire', Effet::OUVERTURE, Etat::LIQUIDATION],
    ['Autre jugement et ordonnance', 'Ouvre la liquidation judiciaire après résolution', Effet::OUVERTURE, Etat::LIQUIDATION],
    ['Autre jugement et ordonnance', 'Jugement prononçant la conversion en liquidation judiciaire', Effet::CONVERSION, Etat::LIQUIDATION],
    ['Autre jugement et ordonnance', 'Arrête un plan de redressement - Durée', Effet::PLAN, null],
    ['Autre jugement et ordonnance', 'RLJ modification du plan de redressement', Effet::PLAN, null],
    ['Autre jugement et ordonnance', "Clôture pour insuffisance d'actif - Date", Effet::FIN, null],
    ['Autre jugement et ordonnance', 'Clôture pour extinction du passif - Date', Effet::FIN, null],
    ['Autre jugement et ordonnance', 'Clôture la procédure de redressement', Effet::FIN, null],
    ['Autre jugement et ordonnance', '  -  Ouvre la procédure de sauvegarde', Effet::OUVERTURE, Etat::SAUVEGARDE],
    ['Autre jugement et ordonnance', 'Ordonnance Juge commissaire : acceptation', Effet::SANS_EFFET, null],
    ['Autre jugement et ordonnance', 'Texte qui cite ensuite : Ouvre la procédure de redressement', Effet::SANS_EFFET, null],
    ['Autre jugement et ordonnance', '', Effet::SANS_EFFET, null],
]);

test('un complément manquant laisse une nature générique sans effet', function (): void {
    expect(NatureJugement::effet('Autre jugement et ordonnance', null))->toEqual(new Effet(Effet::SANS_EFFET));
});

test('la comparaison ignore la casse et confond les apostrophes', function (): void {
    expect(NatureJugement::effet('JUGEMENT D’OUVERTURE DE LIQUIDATION JUDICIAIRE', null))
        ->toEqual(new Effet(Effet::OUVERTURE, Etat::LIQUIDATION));
});

test('toute autre nature est sans effet', function (?string $nature): void {
    expect(NatureJugement::effet($nature, 'Ouvre la procédure de redressement'))->toEqual(new Effet(Effet::SANS_EFFET));
})->with([
    [null],
    ["Dépôt de l'état des créances"],
    ["Dépôt de l'état des créances et du projet de répartition"],
    ['Dépôt du projet de répartition'],
    ['Autre avis de dépôt'],
    ["Liste des créances nées après le jugement d'ouverture d'une procédure de liquidation judiciaire"],
    ["Jugement d'interdiction de gérer"],
    ['Jugement de faillite personnelle'],
    ['Jugement arrêtant un plan de cession'],
    ['Jugement modifiant le plan de cession'],
    ["Autre arrêt de la Cour d'Appel"],
    ["Arrêt de la cour d'appel infirmant une décision soumise à publicité"],
    ['Jugement de désignation des organes de la procédure'],
    ['Jugement modifiant la date de cessation des paiements'],
    ['Ordonnance statuant sur les contestations du projet de répartition'],
    ['Jugement accordant un délai pour déposer la liste des créances'],
]);

test('seul un type d\'effet donne une catégorie particulière', function (?string $type, string $categorie): void {
    expect((new Effet(Effet::OUVERTURE, $type))->categorie())->toBe($categorie);
})->with([
    [Etat::LIQUIDATION, 'liquidation'],
    [Etat::REDRESSEMENT, 'judicial_recovery'],
    [Etat::SAUVEGARDE, 'safeguard'],
    [null, 'other'],
]);
