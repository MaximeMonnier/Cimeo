<?php

namespace App\Domaines\Identite\Regles;

use App\Domaines\Commun\Regles\CodesGeographiques;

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
     * Le code commune décide ; absent, non diffusé ou mal formé, le code postal, comme pour la BAN
     * (`Geocoder`). Limite du repli : Saint-Barthélemy et Saint-Martin ont des codes postaux en
     * 971xx, lus `971` sans leur code commune.
     */
    public static function de(?string $codeCommune, ?string $codePostal): ?string
    {
        $code = self::duCode(
            CodesGeographiques::codeCommune(ValeurDiffusee::lire($codeCommune))
                ?? CodesGeographiques::codePostal(ValeurDiffusee::lire($codePostal))
        );

        return in_array($code, self::CODES, true) ? $code : null;
    }

    /**
     * Codes d'un filtre reçu (URL, signet), réduits aux clés des cartes : une valeur `%` ou `_`
     * ne devient pas un motif. `97` et `98`, que les listes à deux chiffres proposaient, valent
     * tous les codes d'outre-mer qui commencent par eux.
     *
     * @param  array<int, mixed>  $demandes
     * @return list<string>
     */
    public static function filtrerDemandes(array $demandes): array
    {
        $demandes = array_map(fn (mixed $demande): string => is_scalar($demande) ? trim((string) $demande) : '', $demandes);
        $prefixes = array_intersect($demandes, ['97', '98']);

        return array_values(array_filter(
            self::CODES,
            fn (string $code): bool => in_array($code, $demandes, true)
                || (strlen($code) === 3 && in_array(substr($code, 0, 2), $prefixes, true)),
        ));
    }

    /**
     * @param  ?string  $code  un code commune ou postal de forme valable, ou `null`
     */
    private static function duCode(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }

        // Seul un code commune corse a une lettre dans ses deux premiers caractères (forme : `CodesGeographiques`).
        if (! ctype_digit(substr($code, 0, 2))) {
            return '20';
        }

        return str_starts_with($code, '97') || str_starts_with($code, '98')
            ? substr($code, 0, 3)
            : substr($code, 0, 2);
    }
}
