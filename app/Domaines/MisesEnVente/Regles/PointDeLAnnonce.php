<?php

namespace App\Domaines\MisesEnVente\Regles;

use App\Domaines\Identite\Regles\Departement;

/**
 * Le point d'une annonce parmi les communes homonymes rendues par la BAN (R72) : la première dont le
 * département, lu sur son code commune ou son code postal, est celui de l'annonce. Aucune : pas de
 * point, jamais un repli sur la première commune venue, que l'ancien code plaçait parfois à plus de
 * 250 km.
 */
final class PointDeLAnnonce
{
    /**
     * @param  mixed  $communes  les `features` de la réponse de la BAN
     * @return array{latitude: float, longitude: float}|null
     */
    public static function choisir(mixed $communes, string $departement): ?array
    {
        foreach (is_array($communes) ? $communes : [] as $commune) {
            $coordonnees = $commune['geometry']['coordinates'] ?? null;
            $proprietes = $commune['properties'] ?? [];

            if (! is_array($coordonnees) || count($coordonnees) < 2 || ! is_numeric($coordonnees[0]) || ! is_numeric($coordonnees[1])) {
                continue;
            }

            $code = Departement::de(self::texte($proprietes['citycode'] ?? null), self::texte($proprietes['postcode'] ?? null));

            if ($code === $departement) {
                // GeoJSON : longitude, puis latitude.
                return ['latitude' => (float) $coordonnees[1], 'longitude' => (float) $coordonnees[0]];
            }
        }

        return null;
    }

    private static function texte(mixed $valeur): ?string
    {
        return is_scalar($valeur) ? (string) $valeur : null;
    }
}
