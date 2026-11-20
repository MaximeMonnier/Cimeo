<?php

namespace App\Services\Scoring\Criteria;

use App\Models\Company;

class HealthCriterion implements CriterionInterface
{
    /**
     * Scores par statut de santé
     * Plus le score est élevé, plus l'opportunité est intéressante
     *
     * ⚠️ Les clés doivent toutes exister dans l'enum `companies.health_status` — une clé absente
     * est une branche morte silencieuse. `safeguard` en était une : la sauvegarde est qualifiée
     * `collective_procedure` par le domaine procédures (ADR-012), qui vaut les mêmes 20 points.
     */
    protected const HEALTH_SCORES = [
        'judicial_recovery' => 25,       // Redressement = entreprise sauvable, meilleure opportunité
        'collective_procedure' => 20,    // Procédure collective générique (dont sauvegarde)
        'in_difficulty' => 18,          // En difficulté mais pas encore en procédure
        'liquidation' => 12,            // Liquidation = seulement actifs, moins attractif
        'healthy' => 25,                // Saine = excellent (cas rare ici)
        'unknown' => 10,                // Statut inconnu = risqué
    ];

    public function getName(): string
    {
        return 'Statut de santé';
    }

    public function evaluate(Company $company): array
    {
        $status = $company->health_status ?? 'unknown';
        $score = self::HEALTH_SCORES[$status] ?? 10;

        $label = $this->getStatusLabel($status);

        return [
            'score' => $score,
            'max' => 25,
            'details' => $label,
        ];
    }

    protected function getStatusLabel(string $status): string
    {
        return match ($status) {
            'judicial_recovery' => 'Redressement judiciaire ⭐ (Sauvable)',
            'collective_procedure' => 'Procédure collective',
            'in_difficulty' => 'En difficulté',
            'liquidation' => 'Liquidation (Actifs uniquement)',
            'healthy' => 'Entreprise saine',
            default => 'Statut inconnu',
        };
    }
}
