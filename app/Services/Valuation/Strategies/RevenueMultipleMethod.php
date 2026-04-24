<?php

namespace App\Services\Valuation\Strategies;

use App\Models\Company;
use App\Services\Valuation\Contracts\ValuationStrategy;
use App\Services\Valuation\DTOs\MethodResult;
use App\Services\Valuation\HealthCoefficients;
use Illuminate\Support\Facades\Log;

/**
 * Méthode de valorisation basée sur les multiples de chiffre d'affaires
 *
 * Formule: Valeur = CA × Multiple sectoriel × Coefficient de santé
 */
class RevenueMultipleMethod implements ValuationStrategy
{
    /**
     * Limites de sécurité
     */
    protected const MAX_REVENUE = 1000000000;     // CA max: 1Md€
    protected const MIN_REVENUE = 10000;          // CA min: 10k€
    protected const MAX_VALUATION = 500000000;    // Plafond valorisation: 500M€

    /**
     * Multiples de chiffre d'affaires selon le secteur (code NAF)
     * Basés sur des moyennes de marché M&A pour PME françaises
     */
    protected const SECTOR_MULTIPLES = [
        // Tech & Services informatiques (NAF 62, 63)
        '62' => 1.5,  // Programmation, conseil informatique
        '63' => 1.3,  // Services d'information

        // Conseil & Services B2B (NAF 70, 71, 73, 74)
        '70' => 1.2,  // Conseil en gestion
        '71' => 1.0,  // Architecture, ingénierie
        '73' => 1.1,  // Publicité et études de marché
        '74' => 0.9,  // Design, photographie

        // Commerce de gros (NAF 46)
        '46' => 0.4,  // Marges faibles, volumes élevés

        // Industrie & Production (NAF 10-33)
        '10' => 0.6,  // Industries alimentaires
        '20' => 0.8,  // Industrie chimique
        '25' => 0.7,  // Fabrication produits métalliques
        '26' => 1.2,  // Fabrication produits informatiques
        '27' => 0.9,  // Fabrication équipements électriques
        '28' => 0.8,  // Fabrication machines

        // Commerce de détail (NAF 47)
        '47' => 0.3,  // Marges très faibles

        // Restauration (NAF 56)
        '56' => 0.5,  // Marges moyennes, actifs limités

        // Construction (NAF 41, 42, 43)
        '41' => 0.6,
        '42' => 0.7,
        '43' => 0.5,

        // Transport (NAF 49, 50, 51)
        '49' => 0.5,
        '50' => 0.6,
        '51' => 0.7,

        // Hébergement (NAF 55)
        '55' => 0.8,  // Hôtellerie - actifs immobiliers

        // Défaut pour secteurs non listés
        'default' => 0.6,
    ];

    public function getName(): string
    {
        return 'Multiples de chiffre d\'affaires';
    }

    public function isApplicable(Company $company): bool
    {
        // Vérifier qu'il y a des données financières
        $latestFinancial = $company->relationLoaded('financialData')
            ? $company->financialData->sortByDesc('fiscal_year_end')->first()
            : $company->financialData()->orderBy('fiscal_year_end', 'desc')->first();

        if (!$latestFinancial) {
            return false;
        }

        // Vérifier que le CA est dans une fourchette raisonnable
        if (!$latestFinancial->revenue || $latestFinancial->revenue < self::MIN_REVENUE) {
            return false;
        }

        // Rejeter les CA aberrants
        if ($latestFinancial->revenue > self::MAX_REVENUE) {
            \Log::warning("CA aberrant détecté", [
                'company_id' => $company->id,
                'company_name' => $company->name,
                'revenue' => $latestFinancial->revenue,
                'reason' => 'CA > ' . self::MAX_REVENUE . ' (probablement erreur de données)'
            ]);
            return false;
        }

        return true;
    }

    public function calculate(Company $company): MethodResult
    {
        // 1. Récupérer le chiffre d'affaires le plus récent
        $latestFinancial = $company->relationLoaded('financialData')
            ? $company->financialData->sortByDesc('fiscal_year_end')->first()
            : $company->financialData()->orderBy('fiscal_year_end', 'desc')->first();

        $revenue = $latestFinancial->revenue;

        // 2. Déterminer le multiple sectoriel
        $revenueMultiple = $this->getRevenueMultiple($company);

        // 3. Calculer la valeur de base
        $baseValue = $revenue * $revenueMultiple;

        // 4. Appliquer le coefficient de santé
        $healthCoefficient = $this->getHealthCoefficient($company);

        // 5. Ajustements selon la rentabilité
        $profitabilityAdjustment = $this->getProfitabilityAdjustment($latestFinancial);

        // 6. Ajustements selon la croissance
        $growthAdjustment = $this->getGrowthAdjustment($company);

        // 7. Ajustements selon les raisons de difficulté
        $difficultyAdjustment = $this->getDifficultyAdjustment($company);

        // 8. Calcul final
        $finalCoefficient = $healthCoefficient * $profitabilityAdjustment * $growthAdjustment * $difficultyAdjustment;
        $finalValue = (int) ($baseValue * $finalCoefficient);

        // 9. Plafonner la valorisation
        if ($finalValue > self::MAX_VALUATION) {
            \Log::info("Valorisation plafonnée", [
                'company_id' => $company->id,
                'company_name' => $company->name,
                'valuation_calculated' => $finalValue,
                'valuation_capped' => self::MAX_VALUATION,
                'revenue' => $revenue,
            ]);
            $finalValue = self::MAX_VALUATION;
        }

        // 10. Fourchette ±25% (CA plus volatile que effectifs)
        $minValue = (int) ($finalValue * 0.75);
        $maxValue = (int) ($finalValue * 1.25);

        // 11. Déterminer la confiance
        $confidence = $this->determineConfidence($company);

        return new MethodResult(
            method: $this->getName(),
            min: $minValue,
            median: $finalValue,
            max: $maxValue,
            confidence: $confidence,
            details: [
                'chiffre_affaires' => $revenue,
                'secteur' => $company->naf_code,
                'multiple_sectoriel' => $revenueMultiple,
                'valeur_base' => $baseValue,
                'coefficient_sante' => $healthCoefficient,
                'ajustement_rentabilite' => $profitabilityAdjustment,
                'ajustement_croissance' => $growthAdjustment,
                'ajustement_difficultes' => $difficultyAdjustment,
                'coefficient_final' => round($finalCoefficient, 2),
                'annee_fiscale' => $latestFinancial->fiscal_year_end,
            ]
        );
    }

    /**
     * Détermine le multiple de CA selon le secteur
     */
    protected function getRevenueMultiple(Company $company): float
    {
        if (!$company->naf_code) {
            return self::SECTOR_MULTIPLES['default'];
        }

        // Extraire les 2 premiers chiffres du code NAF
        $nafSection = substr($company->naf_code, 0, 2);

        return self::SECTOR_MULTIPLES[$nafSection] ?? self::SECTOR_MULTIPLES['default'];
    }

    /**
     * Détermine le coefficient de santé
     */
    protected function getHealthCoefficient(Company $company): float
    {
        return HealthCoefficients::forRevenueMethod($company->health_status ?? 'unknown');
    }

    /**
     * Calcule l'ajustement selon la rentabilité
     */
    protected function getProfitabilityAdjustment($financialData): float
    {
        if (!$financialData->profit) {
            return 0.90; // -10% si pas de données de profit
        }

        if ($financialData->profit <= 0) {
            return 0.85; // -15% si déficitaire
        }

        // Calculer la marge nette
        $profitMargin = ($financialData->profit / max($financialData->revenue, 1)) * 100;

        if ($profitMargin > 15) {
            return 1.20; // +20% si très rentable
        } elseif ($profitMargin > 10) {
            return 1.15; // +15% si très rentable
        } elseif ($profitMargin > 5) {
            return 1.10; // +10% si rentable
        } elseif ($profitMargin > 2) {
            return 1.05; // +5% si légèrement rentable
        }

        return 1.0;
    }

    /**
     * Calcule l'ajustement selon la croissance
     */
    protected function getGrowthAdjustment(Company $company): float
    {
        // Récupérer les 2 derniers exercices
        $financials = $company->relationLoaded('financialData')
            ? $company->financialData->sortByDesc('fiscal_year_end')->take(2)
            : $company->financialData()->orderBy('fiscal_year_end', 'desc')->limit(2)->get();

        if ($financials->count() < 2) {
            return 1.0; // Pas de données de croissance
        }

        $current = $financials->first();
        $previous = $financials->skip(1)->first();

        if ($previous->revenue <= 0) {
            return 1.0;
        }

        // Calculer le taux de croissance
        $growthRate = (($current->revenue - $previous->revenue) / $previous->revenue) * 100;

        if ($growthRate > 20) {
            return 1.15; // +15% si forte croissance
        } elseif ($growthRate > 10) {
            return 1.10; // +10% si bonne croissance
        } elseif ($growthRate > 5) {
            return 1.05; // +5% si croissance modérée
        } elseif ($growthRate < -10) {
            return 0.90; // -10% si forte décroissance
        } elseif ($growthRate < -5) {
            return 0.95; // -5% si décroissance
        }

        return 1.0;
    }

    /**
     * Calcule l'ajustement selon les raisons de difficulté
     */
    protected function getDifficultyAdjustment(Company $company): float
    {
        $reasonsCount = $company->relationLoaded('difficultyReasons')
            ? $company->difficultyReasons->count()
            : $company->difficultyReasons()->count();

        if ($reasonsCount === 0) {
            return 1.0;
        }

        // -5% par raison de difficulté identifiée (max -25%)
        $penalty = min($reasonsCount * 0.05, 0.25);

        return 1.0 - $penalty;
    }

    /**
     * Détermine le niveau de confiance du calcul
     */
    protected function determineConfidence(Company $company): string
    {
        $score = 0;

        // +2 si données financières récentes (< 2 ans)
        $latestFinancial = $company->relationLoaded('financialData')
            ? $company->financialData->sortByDesc('fiscal_year_end')->first()
            : $company->financialData()->orderBy('fiscal_year_end', 'desc')->first();

        if ($latestFinancial) {
            $yearsDiff = now()->year - date('Y', strtotime($latestFinancial->fiscal_year_end));
            if ($yearsDiff <= 2) {
                $score += 2;
            } else {
                $score += 1; // Données anciennes
            }
        }

        // +1 si secteur identifié
        if ($company->naf_code) {
            $score++;
        }

        // +1 si statut de santé connu
        if ($company->health_status !== 'unknown') {
            $score++;
        }

        // +1 si données de croissance disponibles
        $financialCount = $company->relationLoaded('financialData')
            ? $company->financialData->count()
            : $company->financialData()->count();
        if ($financialCount >= 2) {
            $score++;
        }

        return match(true) {
            $score >= 4 => 'high',
            $score >= 2 => 'medium',
            default => 'low',
        };
    }
}
