<?php

namespace App\Domaines\Scores\Regles;

/**
 * Société de détention (SCI, foncière, holding, gestion de fonds) : un patrimoine, pas une entreprise à
 * céder, de toute taille (`METIER.md`, § Vendeur ; ADR-016). Règle pure.
 */
final class SocieteDeDetention
{
    /**
     * Catégories juridiques INSEE dont l'objet social est la détention. Liste explicite, jamais le
     * préfixe `65` : les sociétés civiles couvrent aussi des SCP de notaires ou d'avocats, des
     * sociétés civiles de moyens et des exploitations agricoles, qui se cèdent.
     */
    public const FORMES = [
        '6521', // Société civile de placement collectif immobilier (SCPI)
        '6534', // Groupement foncier agricole
        '6536', // Groupement forestier
        '6539', // Société civile foncière
        '6540', // Société civile immobilière
        '6541', // Société civile immobilière de construction vente
        '6542', // Société civile d'attribution
        '6599', // Autre société civile
    ];

    /** Préfixes NAF de pure détention financière : une holding prend la forme d'une SAS ou d'une SARL. */
    public const NAF = [
        '64.20', // Activités des sociétés holding
        '66.30', // Gestion de fonds
    ];

    /**
     * @param  string|null  $codeNaf  pointé (`64.20Z`) ou non (`6420Z`)
     */
    public static function est(?string $categorieJuridique, ?string $codeNaf): bool
    {
        if ($categorieJuridique !== null && in_array($categorieJuridique, self::FORMES, true)) {
            return true;
        }

        $code = str_replace('.', '', (string) $codeNaf);

        foreach (self::NAF as $prefixe) {
            if ($code !== '' && str_starts_with($code, str_replace('.', '', $prefixe))) {
                return true;
            }
        }

        return false;
    }
}
