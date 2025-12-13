<?php

namespace App\Services\Valuation\Strategies;

use App\Models\Company;
use App\Services\Valuation\Contracts\ValuationStrategy;
use App\Services\Valuation\DTOs\MethodResult;

/**
 * Méthode de valorisation patrimoniale (actif net comptable)
 *
 * Formule: Valeur = (Actifs - Dettes) × Coefficient de réalisation
 * Particulièrement pertinente pour les liquidations
 */
class PatrimonialMethod implements ValuationStrategy
{
    /**
     * Limites de sécurité
     */
    protected const MAX_ASSETS = 1000000000;      // Actif max: 1Md€
    protected const MAX_VALUATION = 500000000;    // Plafond valorisation: 500M€

    /**
     * Coefficients de réalisation selon le statut
     * Représente la % de l'actif net récupérable en cas de cession
     */
    protected const REALIZATION_COEFFICIENTS = [
        'liquidation' => 0.30,              // 30% (vente forcée, actifs bradés)
        'judicial_recovery' => 0.65,        // 65% (temps de négocier)
        'collective_procedure' => 0.75,     // 75%
        'in_difficulty' => 0.85,            // 85%
        'healthy' => 1.0,                   // 100%
        'unknown' => 0.60,                  // 60% par défaut (prudent)
    ];

    /**
     * Ajustements selon le type d'actifs (basé sur le secteur)
     */
    protected const SECTOR_ASSET_QUALITY = [
        // Secteurs avec actifs facilement réalisables
        '68' => 1.10,  // Activités immobilières
        '46' => 1.05,  // Commerce de gros (stocks facilement vendables)

        // Secteurs avec actifs moyennement réalisables
        '41' => 1.00,  // Construction
        '42' => 1.00,
        '43' => 1.00,
        '47' => 1.00,  // Commerce de détail
        '55' => 1.05,  // Hébergement (immobilier)

        // Secteurs avec actifs difficilement réalisables
        '62' => 0.85,  // Informatique (actifs immatériels)
        '63' => 0.85,
        '70' => 0.80,  // Conseil (peu d'actifs corporels)
        '73' => 0.80,
        '74' => 0.80,

        // Industrie - variable selon les machines
        '10' => 0.90,
        '20' => 0.95,
        '25' => 0.95,
        '26' => 0.90,
        '27' => 0.95,
        '28' => 0.95,

        // Défaut
        'default' => 0.90,
    ];

    public function getName(): string
    {
        return 'Méthode patrimoniale (actif net)';
    }

    public function isApplicable(Company $company): bool
    {
        // Vérifier qu'il y a des données financières
        $latestFinancial = $company->financialData()
            ->orderBy('fiscal_year_end', 'desc')
            ->first();

        if (!$latestFinancial) {
            return false;
        }

        // Vérifier que les actifs et dettes sont renseignés
        if (!isset($latestFinancial->assets) || !isset($latestFinancial->liabilities)) {
            return false;
        }

        // Vérifier que les actifs sont positifs et raisonnables
        if ($latestFinancial->assets <= 0 || $latestFinancial->assets > self::MAX_ASSETS) {
            return false;
        }

        // Calculer l'actif net
        $netAssets = $latestFinancial->assets - $latestFinancial->liabilities;

        // La méthode n'est applicable que si actif net > 0
        if ($netAssets <= 0) {
            return false;
        }

        return true;
    }

    public function calculate(Company $company): MethodResult
    {
        // 1. Récupérer les données financières les plus récentes
        $latestFinancial = $company->financialData()
            ->orderBy('fiscal_year_end', 'desc')
            ->first();

        // 2. Calculer l'actif net comptable
        $assets = $latestFinancial->assets;
        $liabilities = $latestFinancial->liabilities;
        $netAssets = $assets - $liabilities;

        // 3. Appliquer le coefficient de réalisation
        $realizationCoefficient = $this->getRealizationCoefficient($company);

        // 4. Ajustement qualité des actifs selon le secteur
        $assetQualityAdjustment = $this->getAssetQualityAdjustment($company);

        // 5. Ajustement selon l'âge du bilan
        $ageAdjustment = $this->getAgeAdjustment($latestFinancial);

        // 6. Ajustement selon le ratio d'endettement
        $debtAdjustment = $this->getDebtAdjustment($latestFinancial);

        // 7. Calcul final
        $finalCoefficient = $realizationCoefficient * $assetQualityAdjustment * $ageAdjustment * $debtAdjustment;
        $finalValue = (int) ($netAssets * $finalCoefficient);

        // 8. Plafonner la valorisation
        if ($finalValue > self::MAX_VALUATION) {
            \Log::info("Valorisation patrimoniale plafonnée", [
                'company_id' => $company->id,
                'company_name' => $company->name,
                'valuation_calculated' => $finalValue,
                'valuation_capped' => self::MAX_VALUATION,
                'net_assets' => $netAssets,
            ]);
            $finalValue = self::MAX_VALUATION;
        }

        // 9. S'assurer que la valeur est positive
        $finalValue = max(0, $finalValue);

        // 10. Fourchette ±30% (actifs sujets à dépréciation)
        $minValue = (int) ($finalValue * 0.70);
        $maxValue = (int) ($finalValue * 1.30);

        // 11. Déterminer la confiance
        $confidence = $this->determineConfidence($company, $latestFinancial);

        return new MethodResult(
            method: $this->getName(),
            min: $minValue,
            median: $finalValue,
            max: $maxValue,
            confidence: $confidence,
            details: [
                'actifs' => $assets,
                'passifs' => $liabilities,
                'actif_net_comptable' => $netAssets,
                'coefficient_realisation' => $realizationCoefficient,
                'ajustement_qualite_actifs' => $assetQualityAdjustment,
                'ajustement_age' => $ageAdjustment,
                'ajustement_endettement' => $debtAdjustment,
                'coefficient_final' => round($finalCoefficient, 2),
                'annee_fiscale' => $latestFinancial->fiscal_year_end,
                'ratio_endettement' => isset($latestFinancial->debt_ratio) ? round($latestFinancial->debt_ratio * 100, 1) . '%' : 'N/A',
            ]
        );
    }

    /**
     * Détermine le coefficient de réalisation selon le statut
     */
    protected function getRealizationCoefficient(Company $company): float
    {
        return self::REALIZATION_COEFFICIENTS[$company->health_status]
            ?? self::REALIZATION_COEFFICIENTS['unknown'];
    }

    /**
     * Ajustement selon la qualité des actifs (basé sur le secteur)
     */
    protected function getAssetQualityAdjustment(Company $company): float
    {
        if (!$company->naf_code) {
            return self::SECTOR_ASSET_QUALITY['default'];
        }

        // Extraire les 2 premiers chiffres du code NAF
        $nafSection = substr($company->naf_code, 0, 2);

        return self::SECTOR_ASSET_QUALITY[$nafSection] ?? self::SECTOR_ASSET_QUALITY['default'];
    }

    /**
     * Ajustement selon l'âge du bilan
     * Un bilan ancien est moins fiable (actifs dépréciés, créances douteuses)
     */
    protected function getAgeAdjustment($financialData): float
    {
        $yearsDiff = now()->year - date('Y', strtotime($financialData->fiscal_year_end));

        if ($yearsDiff <= 1) {
            return 1.0;  // Données récentes, pas d'ajustement
        } elseif ($yearsDiff <= 2) {
            return 0.95; // -5% si 2 ans
        } elseif ($yearsDiff <= 3) {
            return 0.90; // -10% si 3 ans
        } else {
            return 0.85; // -15% si > 3 ans
        }
    }

    /**
     * Ajustement selon le ratio d'endettement
     * Un endettement élevé réduit la valeur de l'actif net réalisable
     */
    protected function getDebtAdjustment($financialData): float
    {
        if (!isset($financialData->debt_ratio)) {
            return 0.95; // -5% si on ne connaît pas (prudence)
        }

        $debtRatio = $financialData->debt_ratio;

        if ($debtRatio > 0.90) {
            return 0.80; // -20% si très endetté (>90%)
        } elseif ($debtRatio > 0.75) {
            return 0.85; // -15% si fortement endetté (>75%)
        } elseif ($debtRatio > 0.60) {
            return 0.90; // -10% si endetté (>60%)
        } elseif ($debtRatio > 0.40) {
            return 0.95; // -5% si moyennement endetté (>40%)
        }

        return 1.0; // Pas d'ajustement si endettement raisonnable
    }

    /**
     * Détermine le niveau de confiance du calcul
     */
    protected function determineConfidence(Company $company, $financialData): string
    {
        $score = 0;

        // +2 si bilan récent (< 2 ans)
        $yearsDiff = now()->year - date('Y', strtotime($financialData->fiscal_year_end));
        if ($yearsDiff <= 2) {
            $score += 2;
        } else {
            $score += 1;
        }

        // +1 si actifs et passifs bien renseignés
        if ($financialData->assets > 0 && $financialData->liabilities >= 0) {
            $score++;
        }

        // +1 si statut de santé connu
        if ($company->health_status !== 'unknown') {
            $score++;
        }

        // +1 si secteur identifié
        if ($company->naf_code) {
            $score++;
        }

        // Note: La méthode patrimoniale est généralement plus fiable
        // car basée sur des données comptables auditées
        return match(true) {
            $score >= 4 => 'high',
            $score >= 3 => 'medium',
            default => 'low',
        };
    }
}
