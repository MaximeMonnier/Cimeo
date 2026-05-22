<?php

namespace App\Services\Scoring;

use App\Models\Company;
use App\Services\Scoring\Criteria\DifficultyCriterion;
use App\Services\Scoring\Criteria\HealthCriterion;
use App\Services\Scoring\Criteria\SectorCriterion;
use App\Services\Scoring\Criteria\SizeCriterion;
use App\Services\Scoring\Criteria\TimelineCriterion;
use App\Services\Scoring\DTOs\OpportunityScore;

class OpportunityScorer
{
    protected array $criteria;

    public function __construct(SectorCriterion $sectorCriterion)
    {
        $this->criteria = [
            $sectorCriterion,       // 30 points (résolu par le container avec NafService)
            new SizeCriterion(),    // 20 points
            new HealthCriterion(),  // 25 points
            new TimelineCriterion(), // 15 points
            new DifficultyCriterion(), // 10 points
        ];
        // Total max : 100 points — normalisé sur 100 via ($totalScore / $maxScore) * 100
    }

    /**
     * Calcule le score d'opportunité M&A d'une entreprise
     */
    public function score(Company $company): OpportunityScore
    {
        if (!$company->is_target) {
            throw new \InvalidArgumentException(
                "Le scoring ne peut être calculé que pour les entreprises cibles (is_target=true). "
                . "SIREN: {$company->siren}"
            );
        }

        $totalScore = 0;
        $maxScore = 0;
        $criteriaDetails = [];

        // Évaluer chaque critère
        foreach ($this->criteria as $criterion) {
            $result = $criterion->evaluate($company);

            $totalScore += $result['score'];
            $maxScore += $result['max'];

            $criteriaDetails[$criterion->getName()] = $result;
        }

        // Normaliser sur 100 (devrait déjà être le cas, mais par sécurité)
        $finalScore = $maxScore > 0
            ? round(($totalScore / $maxScore) * 100)
            : 0;

        return new OpportunityScore(
            score: $finalScore,
            level: $this->calculateLevel($finalScore),
            confidence: $this->calculateConfidence($company, $criteriaDetails),
            criteria: $criteriaDetails,
            recommendation: $this->generateRecommendation($finalScore, $company, $criteriaDetails)
        );
    }

    /**
     * Détermine le niveau d'opportunité selon le score
     */
    protected function calculateLevel(int $score): string
    {
        return match(true) {
            $score >= 75 => 'excellent',
            $score >= 60 => 'good',
            $score >= 40 => 'medium',
            default => 'low'
        };
    }

    /**
     * Calcule le niveau de confiance du score
     */
    protected function calculateConfidence(Company $company, array $criteria): string
    {
        $dataPoints = 0;

        // Compter les points de données disponibles
        if ($company->effectifs > 0) $dataPoints++;
        if (!empty($company->naf_code)) $dataPoints++;
        if ($company->relationLoaded('procedureTimeline') && $company->procedureTimeline->isNotEmpty()) $dataPoints++;
        if ($company->relationLoaded('difficultyReasons') && $company->difficultyReasons->isNotEmpty()) $dataPoints++;
        if (!empty($company->health_status) && $company->health_status !== 'unknown') $dataPoints++;

        return match(true) {
            $dataPoints >= 4 => 'high',
            $dataPoints >= 3 => 'medium',
            default => 'low'
        };
    }

    /**
     * Génère une recommandation personnalisée
     */
    protected function generateRecommendation(int $score, Company $company, array $criteria): string
    {
        $recommendations = [];

        // Recommandation selon score global
        if ($score >= 75) {
            $recommendations[] = "🌟 Opportunité excellente pour reprise M&A.";
        } elseif ($score >= 60) {
            $recommendations[] = "✅ Opportunité intéressante qui mérite approfondissement.";
        } elseif ($score >= 40) {
            $recommendations[] = "⚠️ Opportunité moyenne avec risques identifiés.";
        } else {
            $recommendations[] = "❌ Opportunité faible. Risques importants.";
        }

        // Points positifs
        $strengths = [];
        foreach ($criteria as $name => $result) {
            if (($result['max'] ?? 0) === 0) continue;
            $percentage = ($result['score'] / $result['max']) * 100;
            if ($percentage >= 80) {
                $strengths[] = strtolower($name);
            }
        }

        if (count($strengths) > 0) {
            $recommendations[] = "Points forts : " . implode(', ', $strengths) . ".";
        }

        // Points d'attention
        $weaknesses = [];
        foreach ($criteria as $name => $result) {
            if (($result['max'] ?? 0) === 0) continue;
            $percentage = ($result['score'] / $result['max']) * 100;
            if ($percentage < 40) {
                $weaknesses[] = strtolower($name);
            }
        }

        if (count($weaknesses) > 0) {
            $recommendations[] = "Points d'attention : " . implode(', ', $weaknesses) . ".";
        }

        // Recommandation selon statut
        if ($company->health_status === 'judicial_recovery') {
            $recommendations[] = "Entreprise en redressement : potentiel de retournement si restructuration réussie.";
        } elseif ($company->health_status === 'liquidation') {
            $recommendations[] = "Liquidation : reprise d'actifs uniquement. Valoriser le fonds de commerce et les immobilisations.";
        }

        // Recommandation données
        $hasFinancial = $company->relationLoaded('financialData')
            ? $company->financialData->isNotEmpty()
            : $company->financialData()->exists();
        if (!$hasFinancial && $score >= 60) {
            $recommendations[] = "💡 Analyse financière recommandée pour confirmer viabilité.";
        }

        return implode(' ', $recommendations);
    }

    /**
     * Calcule les scores pour plusieurs entreprises (batch)
     */
    public function scoreBatch(iterable $companies): array
    {
        $results = [];

        foreach ($companies as $company) {
            $results[$company->id] = $this->score($company);
        }

        return $results;
    }
}
