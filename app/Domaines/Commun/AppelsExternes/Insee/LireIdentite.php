<?php

namespace App\Domaines\Commun\AppelsExternes\Insee;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;

/**
 * Seule lecture de l'identité d'un SIREN à l'API Sirene : l'unité légale, puis son siège, dont
 * l'adresse n'est pas dans la réponse `/siren` (ADR-013).
 */
final class LireIdentite
{
    public const SERVICE = 'insee';

    /** 403 : unité ou établissement non diffusible. */
    private const STATUTS_INTROUVABLE = [404, 403];

    /**
     * Rend null si l'unité est introuvable ; `etablissement` vaut null si le siège l'est.
     *
     * @param  string  $siren  neuf chiffres, déjà validé
     * @return array{uniteLegale: array<string, mixed>, etablissement: array<string, mixed>|null}|null
     *
     * @throws EchecAppelExterne
     */
    public static function lire(Porte $porte, string $siren): ?array
    {
        $connecteur = new InseeConnecteur;
        $unite = $porte->envoyer(self::SERVICE, $connecteur, new LireUniteLegale($siren), [LireUniteLegale::CHAMP_ATTENDU], self::STATUTS_INTROUVABLE);

        if ($unite->introuvable) {
            return null;
        }

        $uniteLegale = $unite->corps['uniteLegale'];

        // Une autre unité (SIREN doublon, rendu par redirection vers celui qui le remplace) n'est
        // pas celle demandée : son identité ne s'écrit pas sous ce SIREN.
        if ($uniteLegale['siren'] !== $siren) {
            return null;
        }
        $nic = $uniteLegale['periodesUniteLegale'][0]['nicSiegeUniteLegale'] ?? null;

        return [
            'uniteLegale' => $uniteLegale,
            'etablissement' => is_string($nic) && preg_match('/^\d{5}$/', $nic) === 1
                ? self::siege($porte, $connecteur, $siren.$nic)
                : null,
        ];
    }

    /**
     * @return array<string, mixed>|null
     *
     * @throws EchecAppelExterne
     */
    private static function siege(Porte $porte, InseeConnecteur $connecteur, string $siret): ?array
    {
        $siege = $porte->envoyer(self::SERVICE, $connecteur, new LireEtablissement($siret), [LireEtablissement::CHAMP_ATTENDU], self::STATUTS_INTROUVABLE);

        return $siege->introuvable || $siege->corps['etablissement']['siret'] !== $siret ? null : $siege->corps['etablissement'];
    }
}
