<?php

namespace App\Support;

/**
 * Niveaux du score M&A — bornes, source unique.
 *
 * ⚠️ Le scorer produit du **36-100, jamais du 0-100** : sur une entreprise déjà en procédure,
 * chaque critère a un minimum non nul (santé ≥ 12, secteur ≥ 12, taille ≥ 5, fraîcheur ≥ 4,
 * difficultés ≥ 3). Des bornes écrites pour une échelle 0-100 laissent donc un palier bas
 * inatteignable — c'est ce qui a maintenu `low` à 5 entreprises sur 42 752. Toute borne se juge
 * sur la distribution réelle, jamais sur l'intuition d'une note sur 100.
 *
 * Miroir front : `resources/js/lib/utils.ts` (`LEVEL_THRESHOLDS`, `getLevelFromScore`).
 */
final class NiveauOpportunite
{
    public const SEUIL_EXCELLENT = 75;
    public const SEUIL_GOOD      = 65;
    public const SEUIL_MEDIUM    = 55;

    /** Du meilleur au moins bon — l'ordre d'affichage des tuiles et des options de filtre. */
    public const NIVEAUX = ['excellent', 'good', 'medium', 'low'];

    public static function fromScore(int|float $score): string
    {
        return match (true) {
            $score >= self::SEUIL_EXCELLENT => 'excellent',
            $score >= self::SEUIL_GOOD      => 'good',
            $score >= self::SEUIL_MEDIUM    => 'medium',
            default                         => 'low',
        };
    }

    /** Bornes affichables d'un niveau, ex. « 65-74 ». */
    public static function plage(string $niveau): string
    {
        return match ($niveau) {
            'excellent' => self::SEUIL_EXCELLENT . '-100',
            'good'      => self::SEUIL_GOOD . '-' . (self::SEUIL_EXCELLENT - 1),
            'medium'    => self::SEUIL_MEDIUM . '-' . (self::SEUIL_GOOD - 1),
            default     => '< ' . self::SEUIL_MEDIUM,
        };
    }
}
