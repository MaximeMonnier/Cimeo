<?php

namespace App\Domaines\Scores\Regles\Reprise;

use App\Support\TrancheEffectif;

/**
 * Taille de l'entreprise : 20 points au plus, lue en tranche d'effectif (ADR-015). Une tranche vide ou inconnue
 * est « Effectifs inconnus », 10 points : elle ne vaut pas « aucun employé ». Les codes `NN` (unité non employeuse) et
 * `00` (aucun salarié au 31 décembre) valent « Aucun employé », 5 points ; une tranche salariée vaut le palier de son
 * effectif approché (`TrancheEffectif::approxHeadcount()`), aux bornes de l'ancien barème.
 */
final class Taille
{
    public const NOM = 'Taille de l\'entreprise';

    public const MAX = 20;

    public const INCONNUE = 10;

    public const AUCUN_EMPLOYE = 5;

    /** Plus grand effectif approché du palier, points et libellé ; le dernier palier n'a pas de borne. */
    private const PALIERS = [
        5 => [12, 'TPE (1-5 employés)'],
        9 => [16, 'Petite équipe (6-9)'],
        20 => [20, 'Sweet spot (10-20) ⭐'],
        50 => [19, 'PME (21-50)'],
        100 => [15, 'Moyenne entreprise (51-100)'],
        250 => [12, 'Grande PME (101-250)'],
    ];

    private const TROP_GRANDE = [8, 'Trop grande (250+)'];

    /**
     * @return array{score: int, max: int, details: string}
     */
    public static function evaluer(?string $tranche): array
    {
        $code = trim((string) $tranche);
        $libelle = TrancheEffectif::label($code);

        if ($libelle === null) {
            return ['score' => self::INCONNUE, 'max' => self::MAX, 'details' => 'Effectifs inconnus'];
        }

        if (! TrancheEffectif::hasDeclaredStaff($code)) {
            return ['score' => self::AUCUN_EMPLOYE, 'max' => self::MAX, 'details' => "{$libelle} - Aucun employé"];
        }

        $effectif = TrancheEffectif::approxHeadcount($code);
        [$score, $palier] = self::TROP_GRANDE;

        foreach (self::PALIERS as $borne => $ligne) {
            if ($effectif <= $borne) {
                [$score, $palier] = $ligne;
                break;
            }
        }

        return ['score' => $score, 'max' => self::MAX, 'details' => "{$libelle} - {$palier}"];
    }
}
