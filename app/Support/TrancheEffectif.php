<?php

namespace App\Support;

/**
 * Tranches d'effectif salarié INSEE (variable `trancheEffectifsUniteLegale`).
 *
 * ⚠️ PIÈGE : le code de tranche N'EST PAS un nombre de salariés.
 *    Le code « 12 » signifie « 20 à 49 salariés », pas « 12 salariés ».
 *    Ne jamais faire `(int) $tranche`. Sens des codes (`NN`, `00`, vide) : ADR-015, § Effectifs.
 *
 * Deux usages : `approxHeadcount()` (valeur numérique approchée, pour trier et filtrer) et
 * `label()` (libellé de la tranche, pour l'affichage).
 *
 * ⚠️ Les valeurs d'`approxHeadcount()` sont celles de l'ancien code de l'Annuaire, gardées pour ne
 *    rien changer aux données déjà en base. Toutes ne sont pas le centre exact de leur
 *    tranche (code 31 = « 200 à 249 » renvoie 300), mais la suite reste strictement croissante,
 *    donc l'ordre de tri est juste. Ne pas les « corriger » sans mesurer l'impact sur le scoring
 *    et la valorisation, qui lisent `companies.effectifs`.
 */
final class TrancheEffectif
{
    /** Code de tranche → nombre de salariés approché (ordre croissant garanti). */
    private const HEADCOUNTS = [
        'NN' => 0,      // Unité non employeuse, ou présumée telle faute de déclaration
        '00' => 0,      // Aucun salarié au 31 décembre, des salariés dans l'année
        '01' => 1,      // 1 ou 2
        '02' => 5,      // 3 à 5
        '03' => 7,      // 6 à 9
        '11' => 12,     // 10 à 19
        '12' => 35,     // 20 à 49
        '21' => 75,     // 50 à 99
        '22' => 150,    // 100 à 199
        '31' => 300,    // 200 à 249
        '32' => 375,    // 250 à 499
        '41' => 750,    // 500 à 999
        '42' => 1500,   // 1 000 à 1 999
        '51' => 3500,   // 2 000 à 4 999
        '52' => 7500,   // 5 000 à 9 999
        '53' => 10000,  // 10 000 et plus
    ];

    /** Code de tranche → libellé officiel INSEE. */
    private const LABELS = [
        'NN' => 'Non employeur',
        '00' => '0 salarié',
        '01' => '1 ou 2 salariés',
        '02' => '3 à 5 salariés',
        '03' => '6 à 9 salariés',
        '11' => '10 à 19 salariés',
        '12' => '20 à 49 salariés',
        '21' => '50 à 99 salariés',
        '22' => '100 à 199 salariés',
        '31' => '200 à 249 salariés',
        '32' => '250 à 499 salariés',
        '41' => '500 à 999 salariés',
        '42' => '1 000 à 1 999 salariés',
        '51' => '2 000 à 4 999 salariés',
        '52' => '5 000 à 9 999 salariés',
        '53' => '10 000 salariés et plus',
    ];

    /**
     * Code de tranche à effectif déclaré → bornes en salariés, celles du libellé. La dernière tranche n'a pas de borne
     * haute officielle : le double de la basse.
     */
    private const BORNES = [
        '01' => [1, 2],
        '02' => [3, 5],
        '03' => [6, 9],
        '11' => [10, 19],
        '12' => [20, 49],
        '21' => [50, 99],
        '22' => [100, 199],
        '31' => [200, 249],
        '32' => [250, 499],
        '41' => [500, 999],
        '42' => [1000, 1999],
        '51' => [2000, 4999],
        '52' => [5000, 9999],
        '53' => [10000, 20000],
    ];

    /**
     * Plafond de plausibilité d'un effectif STOCKÉ, dérivé de la tranche la plus haute.
     *
     * Au-dessus, la valeur n'est pas « très grande » mais corrompue : 24 reprises portaient
     * 250 001, dont une boulangerie. Lu par l'affichage ET par le tri SQL — les deux doivent
     * s'accorder, sinon la première page d'un tri décroissant n'est faite que de « — ».
     */
    public static function maxPlausible(): int
    {
        return max(self::HEADCOUNTS);
    }

    /**
     * Nombre de salariés approché — pour trier et filtrer.
     * Retourne 0 pour un code inconnu ou vide (= « non renseigné »).
     */
    public static function approxHeadcount(?string $tranche): int
    {
        return self::HEADCOUNTS[trim((string) $tranche)] ?? 0;
    }

    /**
     * Libellé de la tranche — pour l'affichage.
     * Retourne null si le code est vide, inconnu, ou désigne une unité non
     * employeuse sans effectif déclaré : l'appelant affiche alors « — ».
     */
    public static function label(?string $tranche): ?string
    {
        return self::LABELS[trim((string) $tranche)] ?? null;
    }

    /**
     * Bornes en salariés d'une tranche à effectif déclaré ; null pour un code vide, `NN`, `00` ou hors liste.
     *
     * @return array{0: int, 1: int}|null
     */
    public static function bornes(?string $tranche): ?array
    {
        return self::BORNES[trim((string) $tranche)] ?? null;
    }

    /** Le code désigne-t-il un effectif salarié réellement déclaré ? */
    public static function hasDeclaredStaff(?string $tranche): bool
    {
        $code = trim((string) $tranche);

        return $code !== '' && $code !== 'NN' && $code !== '00' && isset(self::HEADCOUNTS[$code]);
    }
}
