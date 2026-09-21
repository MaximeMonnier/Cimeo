<?php

namespace App\Support;

/**
 * Société de détention (SCI, foncière, holding) : un patrimoine, pas une entreprise à céder.
 *
 * Deux conditions CUMULÉES — l'OBJET (forme juridique civile de détention, ou NAF de holding)
 * et l'absence de SUBSTANCE (ni salarié ni CA connu). Mesuré sur le périmètre vendeur :
 * 35 545 lignes (23,3 %), dont 1 403 des 1 831 « très probables », zéro avec salarié.
 *
 * ⚠️ `effectifs = 0` vaut « non renseigné » autant que « aucun salarié » (CLAUDE.md §8.5 — 71 %
 *    des vendeurs) : la garde de substance protège les sociétés dont l'effectif est CONNU, pas
 *    les autres. D'où un drapeau rappelable d'un clic, jamais une exclusion en dur.
 */
final class SocietePatrimoniale
{
    /**
     * Catégories juridiques INSEE dont l'objet social EST la détention (`config/formes_juridiques.php`).
     *
     * ⚠️ Liste EXPLICITE, jamais le préfixe `65` : les sociétés civiles couvrent aussi des
     *    entreprises bien vivantes et cessibles — SCP de notaires (13,9 salariés de moyenne),
     *    SCP d'avocats, sociétés civiles de moyens, exploitations agricoles SCEA et EARL.
     *    Le préfixe en aurait marqué 4 800.
     */
    public const FORMES_DE_DETENTION = [
        '6521', // Société civile de placement collectif immobilier (SCPI)
        '6534', // Groupement foncier agricole
        '6536', // Groupement forestier
        '6539', // Société civile foncière
        '6540', // Société civile immobilière                    ← 23 828 vendeurs, effectif moyen 0,01
        '6541', // Société civile immobilière de construction vente
        '6542', // Société civile d'attribution
        '6599', // Autre société civile
    ];

    /**
     * Préfixes NAF de pure détention financière — une holding prend la forme d'une SAS ou d'une
     * SARL, sa forme juridique ne la trahit donc pas.
     */
    public const NAF_DE_DETENTION = [
        '64.20', // Activités des sociétés holding
        '66.30', // Gestion de fonds
    ];

    /**
     * Expression SQL rendant 1 pour une société de détention sans substance.
     *
     * Chaque préfixe NAF est testé dans ses DEUX formes (pointée et non pointée), comme
     * `NafService::buildFamilleSQL()` — l'expression reste ainsi valable quel que soit le format
     * de la colonne, sans `REPLACE()` (qui la rendrait non indexable).
     *
     * @param string $ca expression du dernier CA connu — NULL si aucun exercice déposé
     */
    public static function sqlFlag(string $formeJuridique, string $codeNaf, string $effectifs, string $ca): string
    {
        $formes = "'" . implode("', '", self::FORMES_DE_DETENTION) . "'";

        // Regroupées par longueur : `LEFT(col, n)` impose une longueur par test.
        $parLongueur = [];

        foreach (self::NAF_DE_DETENTION as $prefixe) {
            foreach (array_unique([$prefixe, str_replace('.', '', $prefixe)]) as $forme) {
                $parLongueur[strlen($forme)][] = "'{$forme}'";
            }
        }

        $testsNaf = [];

        foreach ($parLongueur as $longueur => $formes_naf) {
            $testsNaf[] = "LEFT({$codeNaf}, {$longueur}) IN (" . implode(', ', $formes_naf) . ')';
        }

        $objet = "({$formeJuridique} IN ({$formes}) OR " . implode(' OR ', $testsNaf) . ')';

        return "CASE WHEN {$objet}
                      AND COALESCE({$effectifs}, 0) = 0
                      AND COALESCE({$ca}, 0) = 0
                 THEN 1 ELSE 0 END";
    }
}
