<?php

namespace App\Domaines\Scores\Regles\Reprise;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Fraîcheur de la procédure : 15 points au plus, d'après les mois entiers écoulés entre le dernier événement de la
 * procédure et le jour du calcul. Ce nombre entre dans l'empreinte du score (ADR-016) : la note se recalcule le jour
 * où un mois passe. Sans événement, 5 points.
 */
final class Fraicheur
{
    public const NOM = 'Fraîcheur de la procédure';

    public const MAX = 15;

    public const SANS_EVENEMENT = 5;

    /** Mois écoulés au-dessous desquels le palier s'applique, points et libellé ; au-delà : 4 points, « Ancienne ». */
    private const PALIERS = [
        3 => [15, 'Très récente (< 3 mois) ⭐'],
        6 => [14, 'Récente (< 6 mois)'],
        12 => [12, 'Moins d\'un an'],
        18 => [10, '1-1.5 ans'],
        24 => [8, '1.5-2 ans'],
        36 => [6, '2-3 ans'],
    ];

    private const ANCIENNE = [4, 'Ancienne (3+ ans)'];

    /**
     * Mois entiers entre `$evenement` et `$au` ; 0 pour un événement postérieur au jour du calcul.
     */
    public static function mois(CarbonInterface $evenement, CarbonImmutable $au): int
    {
        return max(0, (int) floor($evenement->diffInMonths($au, false)));
    }

    /**
     * @return array{score: int, max: int, details: string}
     */
    public static function evaluer(?CarbonInterface $dernierEvenement, CarbonImmutable $au): array
    {
        if ($dernierEvenement === null) {
            return ['score' => self::SANS_EVENEMENT, 'max' => self::MAX, 'details' => 'Aucune timeline disponible'];
        }

        $mois = self::mois($dernierEvenement, $au);
        [$score, $palier] = self::ANCIENNE;

        foreach (self::PALIERS as $borne => $ligne) {
            if ($mois < $borne) {
                [$score, $palier] = $ligne;
                break;
            }
        }

        return ['score' => $score, 'max' => self::MAX, 'details' => "Dernier événement il y a {$mois} mois - {$palier}"];
    }
}
