<?php

namespace App\Domaines\Identite\Regles;

/**
 * Département d'une adresse, sous les clés des cartes : `resources/js/lib/departmentCoordinates.ts`
 * (Corse `20`, outre-mer sur trois caractères). Un code hors de cette liste est vide : les cartes
 * l'ignoreraient sans erreur.
 */
final class Departement
{
    public const CODES = [
        '01', '02', '03', '04', '05', '06', '07', '08', '09', '10',
        '11', '12', '13', '14', '15', '16', '17', '18', '19', '20',
        '21', '22', '23', '24', '25', '26', '27', '28', '29', '30',
        '31', '32', '33', '34', '35', '36', '37', '38', '39', '40',
        '41', '42', '43', '44', '45', '46', '47', '48', '49', '50',
        '51', '52', '53', '54', '55', '56', '57', '58', '59', '60',
        '61', '62', '63', '64', '65', '66', '67', '68', '69', '70',
        '71', '72', '73', '74', '75', '76', '77', '78', '79', '80',
        '81', '82', '83', '84', '85', '86', '87', '88', '89', '90',
        '91', '92', '93', '94', '95',
        '971', '972', '973', '974', '975', '976',
        '977', '978', '984', '986', '987', '988',
    ];

    /**
     * Le code commune décide ; sans lui, le code postal. Limite du repli : Saint-Barthélemy et
     * Saint-Martin ont des codes postaux en 971xx, lus `971` sans leur code commune.
     */
    public static function de(?string $codeCommune, ?string $codePostal): ?string
    {
        $commune = ValeurDiffusee::lire($codeCommune);

        $code = $commune !== null
            ? self::duCodeCommune(mb_strtoupper($commune))
            : self::duCodePostal(ValeurDiffusee::lire($codePostal));

        return in_array($code, self::CODES, true) ? $code : null;
    }

    private static function duCodeCommune(string $commune): ?string
    {
        if (preg_match('/^2[AB]\d{3}$/', $commune) === 1) {
            return '20';
        }

        if (preg_match('/^\d{5}$/', $commune) !== 1) {
            return null;
        }

        return self::duCodeAChiffres($commune);
    }

    private static function duCodePostal(?string $codePostal): ?string
    {
        if ($codePostal === null || preg_match('/^\d{5}$/', $codePostal) !== 1) {
            return null;
        }

        return self::duCodeAChiffres($codePostal);
    }

    private static function duCodeAChiffres(string $code): string
    {
        return str_starts_with($code, '97') || str_starts_with($code, '98')
            ? substr($code, 0, 3)
            : substr($code, 0, 2);
    }
}
