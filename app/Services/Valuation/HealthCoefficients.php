<?php

namespace App\Services\Valuation;

/**
 * Coefficients de santé centralisés pour les méthodes de valorisation.
 *
 * Les méthodes opérationnelles (effectifs, CA) appliquent des décotes différentes
 * car la méthode CA est plus sensible aux perspectives de l'entreprise.
 */
final class HealthCoefficients
{
    /**
     * Coefficients pour la méthode basée sur les effectifs.
     * Représente la fraction de la valeur théorique récupérable.
     */
    public static function forEmployeeMethod(string $healthStatus): float
    {
        return match ($healthStatus) {
            'liquidation'          => 0.20,  // 20% (actifs seuls)
            'judicial_recovery'    => 0.50,  // 50% (restructuration possible)
            'collective_procedure' => 0.65,  // 65% (procédure engagée)
            'in_difficulty'        => 0.75,  // 75% (difficultés non judiciaires)
            'healthy'              => 1.0,   // 100% (entreprise saine)
            default                => 0.50,  // 50% par défaut (statut inconnu)
        };
    }

    /**
     * Coefficients pour la méthode basée sur le chiffre d'affaires.
     * Décotes plus fortes car la méthode CA valorise la continuité d'exploitation.
     */
    public static function forRevenueMethod(string $healthStatus): float
    {
        return match ($healthStatus) {
            'liquidation'          => 0.15,  // 15% (actifs seuls)
            'judicial_recovery'    => 0.40,  // 40% (restructuration possible)
            'collective_procedure' => 0.60,  // 60% (procédure engagée)
            'in_difficulty'        => 0.75,  // 75% (difficultés non judiciaires)
            'healthy'              => 1.0,   // 100% (entreprise saine)
            default                => 0.50,  // 50% par défaut (statut inconnu)
        };
    }

    /**
     * Coefficients de réalisation pour la méthode patrimoniale (actif net).
     * Représente la % de l'actif net récupérable en cas de cession.
     */
    public static function forPatrimonialMethod(string $healthStatus): float
    {
        return match ($healthStatus) {
            'liquidation'          => 0.30,  // 30% (vente forcée, actifs bradés)
            'judicial_recovery'    => 0.65,  // 65% (temps de négocier)
            'collective_procedure' => 0.75,  // 75%
            'in_difficulty'        => 0.85,  // 85%
            'healthy'              => 1.0,   // 100%
            default                => 0.60,  // 60% par défaut (prudent)
        };
    }
}
