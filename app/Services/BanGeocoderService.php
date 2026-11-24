<?php

namespace App\Services;

use App\Domaines\Commun\AppelsExternes\Ban\BanConnecteur;
use App\Domaines\Commun\AppelsExternes\Ban\GeocoderCommune;
use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;
use Illuminate\Support\Facades\Log;

/**
 * Géocodage d'une commune par la BAN, appelée par la porte (ADR-011).
 *
 * Une panne du service remonte à l'appelant, pour qu'une tâche s'arrête au lieu de rappeler un
 * service qui ne répond plus ; un autre échec rend null.
 */
class BanGeocoderService
{
    public function __construct(private readonly Porte $porte) {}

    /**
     * Géocode une commune (centroïde BAN, type=municipality) → ['lat' => float, 'lng' => float] ou null.
     *
     * Les annonces (`listings`) n'ont pas de code postal — on désambiguïse par département en
     * filtrant les résultats dont le citycode/postcode correspond (gère Corse 2A/2B et DOM 97x/98x).
     *
     * @return array{lat: float, lng: float}|null
     *
     * @throws EchecAppelExterne panne du service
     */
    public function geocodeCommune(string $commune, ?string $dept): ?array
    {
        if (! GeocoderCommune::accepte($commune)) {
            return null;
        }

        try {
            $reponse = $this->porte->envoyer(GeocoderCommune::SERVICE, new BanConnecteur, new GeocoderCommune($commune), [GeocoderCommune::CHAMP_ATTENDU]);
        } catch (EchecAppelExterne $e) {
            EchecAppelExterne::arreterSurPanne($e);
            Log::warning("BAN commune geocoding failed for {$commune}", [
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        $features = $reponse->corps[GeocoderCommune::CHAMP_ATTENDU] ?? [];
        $fallback = null;

        foreach (is_array($features) ? $features : [] as $feature) {
            $coords = $feature['geometry']['coordinates'] ?? null;
            if (! is_array($coords) || count($coords) < 2) {
                continue;
            }

            // 1er résultat valable conservé en repli si aucun ne matche le département.
            $fallback ??= $coords;

            $citycode = (string) ($feature['properties']['citycode'] ?? '');
            $postcode = (string) ($feature['properties']['postcode'] ?? '');

            if ($this->matchesDept($citycode, $postcode, $dept)) {
                // GeoJSON : [longitude, latitude]
                return ['lng' => (float) $coords[0], 'lat' => (float) $coords[1]];
            }
        }

        if ($fallback === null) {
            return null;
        }

        return ['lng' => (float) $fallback[0], 'lat' => (float) $fallback[1]];
    }

    /** Le citycode/postcode BAN appartient-il au département donné ? (Corse 2A/2B, DOM 97x/98x). */
    private function matchesDept(string $citycode, string $postcode, ?string $dept): bool
    {
        if ($dept === null || $dept === '') {
            return false;
        }

        $dept = strtoupper(trim($dept));

        foreach ([$citycode, $postcode] as $code) {
            if ($code === '') {
                continue;
            }
            $two = strtoupper(substr($code, 0, 2));

            // DOM : codes à 3 caractères (971xx…).
            if (in_array($two, ['97', '98'], true)) {
                if (substr($code, 0, 3) === $dept) {
                    return true;
                }

                continue;
            }
            // Métropole + Corse (citycode 2A/2B comparé tel quel au dept brut de l'annonce).
            if ($two === $dept) {
                return true;
            }
        }

        return false;
    }
}
