<?php

namespace App\Services;

use App\Http\Integrations\Ban\BanConnector;
use App\Http\Integrations\Ban\Requests\GetGeocodeRequest;
use Illuminate\Support\Facades\Log;

/**
 * Service de géocodage via l'API BAN (Base Adresse Nationale)
 *
 * API gratuite, sans authentification, sans limite officielle
 * Recommandation : 100ms entre requêtes pour éviter les 429
 */
class BanGeocoderService
{
    protected BanConnector $connector;

    public function __construct()
    {
        $this->connector = new BanConnector;
    }

    /**
     * Géocode une commune (centroïde BAN, type=municipality) → ['lat' => float, 'lng' => float] ou null.
     *
     * Les annonces (`listings`) n'ont pas de code postal — on désambiguïse par département en
     * filtrant les résultats dont le citycode/postcode correspond (gère Corse 2A/2B et DOM 97x/98x).
     */
    public function geocodeCommune(string $commune, ?string $dept): ?array
    {
        $commune = trim($commune);
        if ($commune === '') {
            return null;
        }

        try {
            $request = new GetGeocodeRequest($commune, '', 'municipality', 8);
            $response = $this->connector->send($request);

            if (! $response->successful()) {
                return null;
            }

            $features = $response->json('features') ?? [];
            $fallback = null;

            foreach ($features as $feature) {
                $coords = $feature['geometry']['coordinates'] ?? null;
                if (! $coords || count($coords) < 2) {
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
        } catch (\Throwable $e) {
            Log::warning("BAN commune geocoding failed for {$commune}", [
                'error' => $e->getMessage(),
            ]);

            return null;
        }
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
