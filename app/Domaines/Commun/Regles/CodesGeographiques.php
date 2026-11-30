<?php

namespace App\Domaines\Commun\Regles;

/**
 * La forme valable d'un code commune INSEE et d'un code postal, écrite ici une seule fois : lue par
 * le client de la BAN et par la règle du département.
 */
final class CodesGeographiques
{
    /** Deux chiffres (ou `2A`, `2B` pour la Corse), puis trois chiffres. */
    private const FORME_CODE_COMMUNE = '/^(\d{2}|2[AB])\d{3}$/';

    private const FORME_CODE_POSTAL = '/^\d{5}$/';

    /**
     * Le code commune sans ses blancs, en majuscules, ou `null` s'il n'a pas la bonne forme.
     */
    public static function codeCommune(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }

        $code = mb_strtoupper(trim($code));

        return preg_match(self::FORME_CODE_COMMUNE, $code) === 1 ? $code : null;
    }

    /**
     * Le code postal sans ses blancs, ou `null` s'il n'a pas la bonne forme.
     */
    public static function codePostal(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }

        $code = trim($code);

        return preg_match(self::FORME_CODE_POSTAL, $code) === 1 ? $code : null;
    }
}
