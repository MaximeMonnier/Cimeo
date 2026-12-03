<?php

namespace App\Domaines\Scores\Regles\Reprise;

/**
 * Gravité des difficultés : 10 points au plus, d'après le nombre de raisons identifiées (moins il y en a, mieux c'est).
 * Aucune raison identifiée vaut « inconnu », 5 points : une annonce qui ne cite pas de raison ne dit pas que l'entreprise
 * n'en a pas. Une raison grave retire 2 points, sans descendre sous 2.
 *
 * Raisons de `difficulty_reasons.reason` (ENUM) : `insolvency` et `fraud` sont graves (décision du 2026-12-03, #604) ;
 * les autres valeurs de l'ENUM, dont `liquidity_crisis`, `debt_burden` et `operational_failure`, ne le sont pas, et
 * élargir la gravité est une décision produit.
 */
final class Difficultes
{
    public const NOM = 'Gravité des difficultés';

    public const MAX = 10;

    public const INCONNU = 5;

    public const RAISONS_GRAVES = ['insolvency', 'fraud'];

    private const PLANCHER = 2;

    /** Raisons identifiées → points et libellé, de 1 à 5 ; 6 et plus : 2 points. */
    private const PALIERS = [
        1 => [9, '1 raison identifiée'],
        2 => [7, '2 raisons identifiées'],
        3 => [5, '3 raisons identifiées ⚠️'],
        4 => [3, '4-5 raisons ⚠️⚠️'],
        5 => [3, '4-5 raisons ⚠️⚠️'],
    ];

    private const TRES_COMPLEXE = [2, '6+ raisons ⚠️⚠️⚠️ (Très complexe)'];

    /**
     * @return array{score: int, max: int, details: string}
     */
    public static function evaluer(int $raisons, int $raisonsGraves): array
    {
        if ($raisons === 0) {
            return ['score' => self::INCONNU, 'max' => self::MAX, 'details' => '0 raison(s) - Aucune raison identifiée (inconnu)'];
        }

        [$score, $libelle] = self::PALIERS[$raisons] ?? self::TRES_COMPLEXE;

        if ($raisonsGraves > 0) {
            $score = max(self::PLANCHER, $score - $raisonsGraves * 2);
            $libelle .= " dont {$raisonsGraves} grave(s)";
        }

        return ['score' => $score, 'max' => self::MAX, 'details' => "{$raisons} raison(s) - {$libelle}"];
    }
}
