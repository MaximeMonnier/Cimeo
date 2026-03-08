<?php

namespace App\Services\Valuation\Strategies;

use App\Models\Company;
use App\Services\Valuation\Contracts\ValuationStrategy;
use App\Services\Valuation\DTOs\MethodResult;
use App\Services\Valuation\HealthCoefficients;
use Illuminate\Support\Facades\Log;

/**
 * Méthode de valorisation basée sur les effectifs
 *
 * Formule: Valeur = Effectifs × Prix par employé × Coefficient de santé
 */
class EmployeeMultipleMethod implements ValuationStrategy
{
    /**
     * Limites de sécurité pour éviter les valorisations aberrantes
     */
    protected const MAX_EMPLOYEES = 10000;        // Effectifs max raisonnable pour PME en difficulté
    protected const MIN_EMPLOYEES = 1;            // Effectifs min
    protected const MAX_VALUATION = 500000000;    // Plafond valorisation: 500M€
    protected const SUSPICIOUS_EMPLOYEES = 100000; // Seuil de suspicion (probablement erreur de données)

    /**
     * Prix par employé selon le secteur (code NAF)
     */
    protected const SECTOR_MULTIPLES = [
        // Tech & Services informatiques (NAF 62, 63)
        '62' => 100000,  // Programmation, conseil informatique
        '63' => 90000,   // Services d'information

        // Conseil & Services B2B (NAF 70, 71, 73, 74)
        '70' => 80000,   // Conseil en gestion
        '71' => 75000,   // Architecture, ingénierie
        '73' => 70000,   // Publicité et études de marché
        '74' => 70000,   // Design, photographie

        // Commerce de gros (NAF 46)
        '46' => 65000,

        // Industrie & Production (NAF 10-33)
        '10' => 90000,   // Industries alimentaires
        '20' => 95000,   // Industrie chimique
        '25' => 100000,  // Fabrication produits métalliques
        '26' => 110000,  // Fabrication produits informatiques
        '27' => 105000,  // Fabrication équipements électriques
        '28' => 100000,  // Fabrication machines

        // Commerce de détail (NAF 47)
        '47' => 50000,

        // Restauration (NAF 56)
        '56' => 40000,

        // Construction (NAF 41, 42, 43)
        '41' => 70000,
        '42' => 75000,
        '43' => 65000,

        // Transport (NAF 49, 50, 51)
        '49' => 60000,
        '50' => 65000,
        '51' => 70000,

        // Hébergement (NAF 55)
        '55' => 45000,

        // Défaut pour secteurs non listés
        'default' => 60000,
    ];

    public function getName(): string
    {
        return 'Multiples d\'effectifs';
    }

    public function isApplicable(Company $company): bool
    {
        // Vérifier que les effectifs sont connus et dans une fourchette raisonnable
        if (!$company->effectifs || $company->effectifs < self::MIN_EMPLOYEES) {
            return false;
        }

        // Rejeter les effectifs aberrants (probablement erreurs de données)
        if ($company->effectifs > self::MAX_EMPLOYEES) {
            Log::warning("Effectifs aberrants détectés", [
                'company_id' => $company->id,
                'company_name' => $company->name,
                'effectifs' => $company->effectifs,
                'reason' => 'Effectifs > ' . self::MAX_EMPLOYEES . ' (probablement erreur de données)'
            ]);
            return false;
        }

        return true;
    }

    public function calculate(Company $company): MethodResult
    {
        // 1. Déterminer le prix par employé selon le secteur
        $pricePerEmployee = $this->getPricePerEmployee($company);

        // 2. Calculer la valeur de base
        $baseValue = $company->effectifs * $pricePerEmployee;

        // 3. Appliquer le coefficient de santé
        $healthCoefficient = $this->getHealthCoefficient($company);

        // 4. Ajustements selon les raisons de difficulté
        $difficultyAdjustment = $this->getDifficultyAdjustment($company);

        // 5. Ajustements selon les données financières (si disponibles)
        $financialAdjustment = $this->getFinancialAdjustment($company);

        // 6. Calcul final
        $finalCoefficient = $healthCoefficient * $difficultyAdjustment * $financialAdjustment;
        $finalValue = (int) ($baseValue * $finalCoefficient);

        // 6b. Plafonner la valorisation pour sécurité
        if ($finalValue > self::MAX_VALUATION) {
            Log::info("Valorisation plafonnée", [
                'company_id' => $company->id,
                'company_name' => $company->name,
                'valuation_calculated' => $finalValue,
                'valuation_capped' => self::MAX_VALUATION,
                'effectifs' => $company->effectifs,
            ]);
            $finalValue = self::MAX_VALUATION;
        }

        // 7. Fourchette ±20%
        $minValue = (int) ($finalValue * 0.80);
        $maxValue = (int) ($finalValue * 1.20);

        // 8. Déterminer la confiance
        $confidence = $this->determineConfidence($company);

        return new MethodResult(
            method: $this->getName(),
            min: $minValue,
            median: $finalValue,
            max: $maxValue,
            confidence: $confidence,
            details: [
                'effectifs' => $company->effectifs,
                'secteur' => $company->naf_code,
                'prix_par_employe' => $pricePerEmployee,
                'valeur_base' => $baseValue,
                'coefficient_sante' => $healthCoefficient,
                'ajustement_difficultes' => $difficultyAdjustment,
                'ajustement_financier' => $financialAdjustment,
                'coefficient_final' => round($finalCoefficient, 2),
            ]
        );
    }

    /**
     * Détermine le prix par employé selon le secteur
     */
    protected function getPricePerEmployee(Company $company): int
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
        return HealthCoefficients::forEmployeeMethod($company->health_status ?? 'unknown');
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
     * Calcule l'ajustement selon les données financières
     */
    protected function getFinancialAdjustment(Company $company): float
    {
        $latestFinancial = $company->relationLoaded('financialData')
            ? $company->financialData->sortByDesc('fiscal_year_end')->first()
            : $company->financialData()->orderBy('fiscal_year_end', 'desc')->first();

        if (!$latestFinancial) {
            return 1.0; // Pas de données financières, pas d'ajustement
        }

        $adjustment = 1.0;

        // Bonus si entreprise profitable
        if ($latestFinancial->profit > 0) {
            $profitabilityRatio = ($latestFinancial->profit / max($latestFinancial->revenue, 1)) * 100;

            if ($profitabilityRatio > 10) {
                $adjustment += 0.15; // +15% si très profitable
            } elseif ($profitabilityRatio > 5) {
                $adjustment += 0.10; // +10% si profitable
            } else {
                $adjustment += 0.05; // +5% si légèrement profitable
            }
        }

        // Malus si endettement élevé
        if ($latestFinancial->debt_ratio > 0.7) {
            $adjustment -= 0.10; // -10% si endettement > 70%
        }

        // Malus si liquidité faible
        if ($latestFinancial->liquidity_ratio < 1.0) {
            $adjustment -= 0.05; // -5% si liquidité < 1
        }

        // Limiter l'ajustement entre 0.7 et 1.3
        return max(0.7, min(1.3, $adjustment));
    }

    /**
     * Détermine le niveau de confiance du calcul
     */
    protected function determineConfidence(Company $company): string
    {
        $score = 0;

        // +1 si effectifs connus
        if ($company->effectifs > 0) {
            $score++;
        }

        // +1 si secteur identifié
        if ($company->naf_code) {
            $score++;
        }

        // +1 si statut de santé connu
        if ($company->health_status !== 'unknown') {
            $score++;
        }

        // +1 si données financières disponibles
        $hasFinancialData = $company->relationLoaded('financialData')
            ? $company->financialData->isNotEmpty()
            : $company->financialData()->exists();
        if ($hasFinancialData) {
            $score++;
        }

        // +1 si raisons de difficulté identifiées
        $hasDifficultyReasons = $company->relationLoaded('difficultyReasons')
            ? $company->difficultyReasons->isNotEmpty()
            : $company->difficultyReasons()->exists();
        if ($hasDifficultyReasons) {
            $score++;
        }

        return match(true) {
            $score >= 4 => 'high',
            $score >= 2 => 'medium',
            default => 'low',
        };
    }
}
