<?php

namespace App\Domaines\Scores\Regles\Reprise;

use App\Services\NafService;

/**
 * Attractivité du secteur : 30 points au plus, lus dans `config/naf.php` par `NafService` ; un code NAF absent
 * vaut la moitié, 15.
 */
final class Secteur
{
    public const NOM = 'Attractivité du secteur';

    public const MAX = 30;

    public const SANS_SECTEUR = 15;

    /**
     * @return array{score: int, max: int, details: string}
     */
    public static function evaluer(?string $codeNaf, NafService $naf): array
    {
        if ($codeNaf === null || trim($codeNaf) === '') {
            return ['score' => self::SANS_SECTEUR, 'max' => self::MAX, 'details' => 'Secteur non renseigné'];
        }

        return [
            'score' => $naf->scoreValue($codeNaf),
            'max' => self::MAX,
            'details' => $naf->shortLabel($codeNaf).' (NAF '.$naf->divisionCode($codeNaf).')',
        ];
    }
}
