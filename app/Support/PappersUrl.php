<?php

namespace App\Support;

/**
 * Lien vers la fiche publique Pappers d'une entreprise.
 *
 * ⚠️ Rien à voir avec `PappersConnector` (API payante, `api.pappers.fr`, jamais activée — §11) :
 * c'est une URL du site public, gratuite et sans clé.
 */
final class PappersUrl
{
    private const BASE = 'https://www.pappers.fr/entreprise/';

    /**
     * ⚠️ La fiche est indexée par SIREN (9 chiffres), PAS par SIRET — celui-ci désigne un
     * établissement. Vérifié : `/entreprise/305147498` répond 301 vers
     * `/entreprise/acecor-cotep-305147498`, puis 200 — le slug n'a pas à être calculé.
     */
    public static function forSiren(mixed $siren): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $siren);

        return strlen((string) $digits) === 9 ? self::BASE . $digits : null;
    }
}
