<?php

namespace App\Domaines\Identite\Regles;

use App\Domaines\Commun\Regles\CodesGeographiques;
use Illuminate\Support\Str;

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
     * Noms des départements, ceux de `name` dans `resources/js/lib/departmentCoordinates.ts`, plus
     * les deux départements corses, que les cartes agrègent sous `20` : un test les compare.
     */
    public const NOMS = [
        'Ain' => '01',
        'Aisne' => '02',
        'Allier' => '03',
        'Alpes-de-Haute-Provence' => '04',
        'Hautes-Alpes' => '05',
        'Alpes-Maritimes' => '06',
        'Ardèche' => '07',
        'Ardennes' => '08',
        'Ariège' => '09',
        'Aube' => '10',
        'Aude' => '11',
        'Aveyron' => '12',
        'Bouches-du-Rhône' => '13',
        'Calvados' => '14',
        'Cantal' => '15',
        'Charente' => '16',
        'Charente-Maritime' => '17',
        'Cher' => '18',
        'Corrèze' => '19',
        'Corse' => '20',
        'Corse-du-Sud' => '20',
        'Haute-Corse' => '20',
        'Côte-d\'Or' => '21',
        'Côtes-d\'Armor' => '22',
        'Creuse' => '23',
        'Dordogne' => '24',
        'Doubs' => '25',
        'Drôme' => '26',
        'Eure' => '27',
        'Eure-et-Loir' => '28',
        'Finistère' => '29',
        'Gard' => '30',
        'Haute-Garonne' => '31',
        'Gers' => '32',
        'Gironde' => '33',
        'Hérault' => '34',
        'Ille-et-Vilaine' => '35',
        'Indre' => '36',
        'Indre-et-Loire' => '37',
        'Isère' => '38',
        'Jura' => '39',
        'Landes' => '40',
        'Loir-et-Cher' => '41',
        'Loire' => '42',
        'Haute-Loire' => '43',
        'Loire-Atlantique' => '44',
        'Loiret' => '45',
        'Lot' => '46',
        'Lot-et-Garonne' => '47',
        'Lozère' => '48',
        'Maine-et-Loire' => '49',
        'Manche' => '50',
        'Marne' => '51',
        'Haute-Marne' => '52',
        'Mayenne' => '53',
        'Meurthe-et-Moselle' => '54',
        'Meuse' => '55',
        'Morbihan' => '56',
        'Moselle' => '57',
        'Nièvre' => '58',
        'Nord' => '59',
        'Oise' => '60',
        'Orne' => '61',
        'Pas-de-Calais' => '62',
        'Puy-de-Dôme' => '63',
        'Pyrénées-Atlantiques' => '64',
        'Hautes-Pyrénées' => '65',
        'Pyrénées-Orientales' => '66',
        'Bas-Rhin' => '67',
        'Haut-Rhin' => '68',
        'Rhône' => '69',
        'Haute-Saône' => '70',
        'Saône-et-Loire' => '71',
        'Sarthe' => '72',
        'Savoie' => '73',
        'Haute-Savoie' => '74',
        'Paris' => '75',
        'Seine-Maritime' => '76',
        'Seine-et-Marne' => '77',
        'Yvelines' => '78',
        'Deux-Sèvres' => '79',
        'Somme' => '80',
        'Tarn' => '81',
        'Tarn-et-Garonne' => '82',
        'Var' => '83',
        'Vaucluse' => '84',
        'Vendée' => '85',
        'Vienne' => '86',
        'Haute-Vienne' => '87',
        'Vosges' => '88',
        'Yonne' => '89',
        'Territoire de Belfort' => '90',
        'Essonne' => '91',
        'Hauts-de-Seine' => '92',
        'Seine-Saint-Denis' => '93',
        'Val-de-Marne' => '94',
        'Val-d\'Oise' => '95',
        'Guadeloupe' => '971',
        'Martinique' => '972',
        'Guyane' => '973',
        'La Réunion' => '974',
        'Saint-Pierre-et-Miquelon' => '975',
        'Mayotte' => '976',
        'Saint-Barthélemy' => '977',
        'Saint-Martin' => '978',
        'Terres australes et antarctiques françaises' => '984',
        'Wallis-et-Futuna' => '986',
        'Polynésie française' => '987',
        'Nouvelle-Calédonie' => '988',
    ];

    /** @var array<string, string>|null code par nom normalisé (`normaliser()`) */
    private static ?array $parNom = null;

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
     * Département écrit dans une annonce ou un article, sous les clés des cartes : un code de deux
     * ou trois caractères, entouré ou non de parenthèses (`75`, `(75)`, `2A`, `2b`, `971`), ou le nom
     * d'un département, casse, accents et apostrophes ignorés, tirets ou espaces entre les mots
     * (`Corse-du-Sud` et `Haute-Corse` donnent `20`, `val-doise` donne `95`).
     * Tout autre texte, et tout code hors des clés des cartes, est vide.
     */
    public static function duTexte(?string $texte): ?string
    {
        $normalise = self::normaliser((string) $texte);

        if (preg_match('/^(\d{2,3}|2[ab])$/', $normalise) === 1) {
            // 2A et 2B : la Corse, que les cartes agrègent sous `20`.
            $code = in_array($normalise, ['2a', '2b'], true) ? '20' : $normalise;

            return in_array($code, self::CODES, true) ? $code : null;
        }

        // Chaque nom sous ses deux formes : apostrophe lue comme une espace (`val d oise`) ou retirée (`val doise`).
        if (self::$parNom === null) {
            self::$parNom = [];

            foreach (self::NOMS as $nom => $code) {
                self::$parNom[self::normaliser($nom)] = $code;
                self::$parNom[self::normaliser(str_replace(["'", '’'], '', $nom))] = $code;
            }
        }

        return self::$parNom[$normalise] ?? null;
    }

    /**
     * Minuscules sans accent, mots séparés d'une espace : `Val-d'Oise` donne `val d oise`.
     */
    private static function normaliser(string $texte): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($texte))));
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
