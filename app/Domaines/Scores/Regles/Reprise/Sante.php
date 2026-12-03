<?php

namespace App\Domaines\Scores\Regles\Reprise;

use App\Domaines\Scores\Regles\MarqueFragile;

/**
 * Statut de santé : 25 points au plus. Les clés sont celles de `companies.health_status` (valeurs de
 * `MarqueFragile`) ; une valeur hors liste vaut « inconnu », 10 points. `healthy` n'est plus écrit par le domaine mais
 * reste lisible sur d'anciennes lignes.
 */
final class Sante
{
    public const NOM = 'Statut de santé';

    public const MAX = 25;

    public const INCONNU = 10;

    private const POINTS = [
        MarqueFragile::REDRESSEMENT => 25,
        MarqueFragile::PROCEDURE => 20,
        MarqueFragile::EN_DIFFICULTE => 18,
        MarqueFragile::LIQUIDATION => 12,
        'healthy' => 25,
        MarqueFragile::INCONNUE => self::INCONNU,
    ];

    private const LIBELLES = [
        MarqueFragile::REDRESSEMENT => 'Redressement judiciaire ⭐ (Sauvable)',
        MarqueFragile::PROCEDURE => 'Procédure collective',
        MarqueFragile::EN_DIFFICULTE => 'En difficulté',
        MarqueFragile::LIQUIDATION => 'Liquidation (Actifs uniquement)',
        'healthy' => 'Entreprise saine',
    ];

    /**
     * @return array{score: int, max: int, details: string}
     */
    public static function evaluer(?string $sante): array
    {
        return [
            'score' => self::POINTS[$sante ?? ''] ?? self::INCONNU,
            'max' => self::MAX,
            'details' => self::LIBELLES[$sante ?? ''] ?? 'Statut inconnu',
        ];
    }
}
