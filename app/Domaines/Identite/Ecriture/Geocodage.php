<?php

namespace App\Domaines\Identite\Ecriture;

use App\Domaines\Commun\AppelsExternes\Ban\Geocoder;
use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\ReponseExterne;
use App\Domaines\Commun\Provenance\Provenance;
use App\Models\Company;
use Carbon\CarbonInterface;

/**
 * Seul code qui écrit le point d'une entreprise et son dernier essai (règle 1 de l'ADR-010,
 * ADR-013) : `latitude` et `longitude` au groupe de provenance `geocodage`, `geocodage_echec_le`
 * et `geocodage_adresse`, l'empreinte de l'adresse essayée.
 */
final class Geocodage
{
    public const SOURCE = 'ban';

    /** Sous ce score, le point rendu par la BAN n'est pas celui de l'adresse : un échec. */
    private const SCORE_MIN = 0.5;

    public static function empreinte(Company $entreprise): string
    {
        return md5($entreprise->address.'|'.($entreprise->postal_code ?? '').'|'.($entreprise->code_commune ?? ''));
    }

    /**
     * Point posé par l'ancien géocodage : gardé, l'adresse qui l'a donné devient celle essayée.
     */
    public static function garderLePoint(Company $entreprise, string $empreinte): void
    {
        $entreprise->geocodage_adresse = $empreinte;
        $entreprise->save();
    }

    /**
     * Pose le point rendu par la BAN ; sans résultat sûr, date l'échec et laisse le point.
     *
     * @throws EchecAppelExterne premier résultat mal formé : rien n'est écrit
     */
    public static function ecrire(Company $entreprise, string $empreinte, ReponseExterne $reponse, CarbonInterface $le): void
    {
        $point = self::point($reponse);

        if ($point === null) {
            self::echec($entreprise, $empreinte, $le);

            return;
        }

        $entreprise->geocodage_adresse = $empreinte;
        $entreprise->geocodage_echec_le = null;
        Provenance::ecrire($entreprise, 'geocodage', $point, self::SOURCE, $le);
    }

    /**
     * L'adresse n'a pas de point sûr : l'échec est daté, le point laissé tel quel.
     */
    public static function echec(Company $entreprise, string $empreinte, CarbonInterface $le): void
    {
        $entreprise->geocodage_adresse = $empreinte;
        $entreprise->geocodage_echec_le = $le;
        $entreprise->save();
    }

    /**
     * @return array{latitude: float, longitude: float}|null null : aucun résultat, ou score trop bas
     *
     * @throws EchecAppelExterne
     */
    private static function point(ReponseExterne $reponse): ?array
    {
        $resultats = $reponse->corps[Geocoder::CHAMP_ATTENDU];

        if (! is_array($resultats)) {
            throw self::malFormee($reponse);
        }

        if ($resultats === []) {
            return null;
        }

        $premier = reset($resultats);
        $score = is_array($premier) ? ($premier['properties']['score'] ?? null) : null;
        $coordonnees = is_array($premier) ? ($premier['geometry']['coordinates'] ?? null) : null;

        if (! is_int($score) && ! is_float($score)) {
            throw self::malFormee($reponse);
        }

        if ($score < self::SCORE_MIN) {
            return null;
        }

        if (! is_array($coordonnees) || ! self::nombre($coordonnees[0] ?? null) || ! self::nombre($coordonnees[1] ?? null)) {
            throw self::malFormee($reponse);
        }

        // GeoJSON : la longitude d'abord.
        return ['latitude' => (float) $coordonnees[1], 'longitude' => (float) $coordonnees[0]];
    }

    private static function nombre(mixed $valeur): bool
    {
        return is_int($valeur) || is_float($valeur);
    }

    private static function malFormee(ReponseExterne $reponse): EchecAppelExterne
    {
        return new EchecAppelExterne(Geocoder::SERVICE, $reponse->statut, 'premier résultat mal formé');
    }
}
