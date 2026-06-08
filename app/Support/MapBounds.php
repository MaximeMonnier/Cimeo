<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Cadre visible d'une carte (north/south/east/west) extrait d'une requête HTTP.
 *
 * Utilisé par les endpoints companies-map (markers individuels au zoom ≥ 8 : carte d'accueil HomeMap)
 * pour ne renvoyer que les points réellement dans le cadre courant — couverture locale COMPLÈTE,
 * sans que le plafond de résultats ne tronque des points pourtant en vue (cf. le piège du filtre
 * « département + padding 1,5° » qui ramène ~9 départements et sature le plafond).
 */
class MapBounds
{
    /**
     * @return array{north:float,south:float,east:float,west:float}|null  null si absent/invalide
     */
    public static function fromRequest(Request $request): ?array
    {
        foreach (['north', 'south', 'east', 'west'] as $key) {
            if (! is_numeric($request->input($key))) {
                return null;
            }
        }

        $north = (float) $request->input('north');
        $south = (float) $request->input('south');
        $east  = (float) $request->input('east');
        $west  = (float) $request->input('west');

        // Sanity : bornes ordonnées (sinon on ignore le filtre plutôt que de renvoyer un cadre vide).
        if ($north <= $south || $east <= $west) {
            return null;
        }

        return compact('north', 'south', 'east', 'west');
    }
}
