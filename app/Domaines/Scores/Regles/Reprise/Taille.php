<?php

namespace App\Domaines\Scores\Regles\Reprise;

use App\Support\TrancheEffectif;

/**
 * Taille de l'entreprise : 20 points au plus, lue en tranche d'effectif (ADR-015). Une tranche vide ou inconnue
 * est « Effectifs inconnus », 10 points : elle ne vaut pas « aucun employé ». Le code `NN` aussi : l'INSEE l'écrit à la
 * place des valeurs vides (ADR-015), il ne dit pas que l'unité n'a aucun salarié. Seul `00` (aucun salarié au 31 décembre)
 * vaut « Aucun employé », 5 points ; une tranche salariée vaut le palier de
 * l'ancien barème où tombent ses salariés, lu par le code et non par `TrancheEffectif::approxHeadcount()` : celui-ci
 * range « 200 à 249 salariés » à 300, au-dessus du palier « 101-250 ».
 */
final class Taille
{
    public const NOM = 'Taille de l\'entreprise';

    public const MAX = 20;

    public const INCONNUE = 10;

    public const AUCUN_EMPLOYE = 5;

    private const NON_EMPLOYEUR = 'NN';

    private const TPE = [12, 'TPE (1-5 employés)'];

    private const PETITE_EQUIPE = [16, 'Petite équipe (6-9)'];

    private const SWEET_SPOT = [20, 'Sweet spot (10-20) ⭐'];

    private const PME = [19, 'PME (21-50)'];

    private const MOYENNE = [15, 'Moyenne entreprise (51-100)'];

    private const GRANDE_PME = [12, 'Grande PME (101-250)'];

    private const TROP_GRANDE = [8, 'Trop grande (250+)'];

    /** Code de tranche salariée → points et libellé du palier. */
    private const PALIERS = [
        '01' => self::TPE,
        '02' => self::TPE,
        '03' => self::PETITE_EQUIPE,
        '11' => self::SWEET_SPOT,
        '12' => self::PME,
        '21' => self::MOYENNE,
        '22' => self::GRANDE_PME,
        '31' => self::GRANDE_PME,
    ];

    /**
     * @return array{score: int, max: int, details: string}
     */
    public static function evaluer(?string $tranche): array
    {
        $code = trim((string) $tranche);
        $libelle = TrancheEffectif::label($code);

        if ($libelle === null || $code === self::NON_EMPLOYEUR) {
            return ['score' => self::INCONNUE, 'max' => self::MAX, 'details' => 'Effectifs inconnus'];
        }

        if (! TrancheEffectif::hasDeclaredStaff($code)) {
            return ['score' => self::AUCUN_EMPLOYE, 'max' => self::MAX, 'details' => "{$libelle} - Aucun employé"];
        }

        [$score, $palier] = self::PALIERS[$code] ?? self::TROP_GRANDE;

        return ['score' => $score, 'max' => self::MAX, 'details' => "{$libelle} - {$palier}"];
    }
}
