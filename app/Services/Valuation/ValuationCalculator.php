<?php

namespace App\Services\Valuation;

use App\Models\Company;
use App\Services\Valuation\Contracts\ValuationStrategy;
use App\Services\Valuation\DTOs\ValuationResult;
use App\Services\Valuation\Strategies\EmployeeMultipleMethod;
use App\Services\Valuation\Strategies\RevenueMultipleMethod;
use App\Services\Valuation\Strategies\PatrimonialMethod;

/**
 * Calculateur de valorisation d'entreprises
 *
 * Utilise plusieurs méthodes de valorisation et agrège les résultats
 */
class ValuationCalculator
{
    /**
     * @var ValuationStrategy[]
     */
    protected array $strategies;

    public function __construct()
    {
        // Enregistrer toutes les stratégies disponibles
        // L'ordre détermine la priorité en cas de conflit
        $this->strategies = [
            new RevenueMultipleMethod(),    // Priorité 1: Multiple de CA (si données financières)
            new PatrimonialMethod(),         // Priorité 2: Actif net (si bilan complet)
            new EmployeeMultipleMethod(),    // Priorité 3: Effectifs (toujours applicable)
        ];
    }

    /**
     * Calcule la valorisation d'une entreprise
     *
     * Utilise toutes les méthodes applicables et fait une moyenne pondérée
     */
    public function calculate(Company $company): ValuationResult
    {
        $results = [];

        // Appliquer chaque stratégie applicable
        foreach ($this->strategies as $strategy) {
            if ($strategy->isApplicable($company)) {
                $results[] = $strategy->calculate($company);
            }
        }

        // Si aucune méthode applicable
        if (empty($results)) {
            return new ValuationResult(
                min: 0,
                median: 0,
                max: 0,
                confidence: 'low',
                methods: [],
                explanation: 'Données insuffisantes pour calculer une valorisation. Aucune méthode applicable.',
                details: []
            );
        }

        // Agréger les résultats
        return $this->aggregateResults($company, $results);
    }

    /**
     * Agrège les résultats de plusieurs méthodes
     */
    protected function aggregateResults(Company $company, array $results): ValuationResult
    {
        $count = count($results);

        // Calculer les moyennes
        $avgMin = (int) (array_sum(array_column($results, 'min')) / $count);
        $avgMedian = (int) (array_sum(array_column($results, 'median')) / $count);
        $avgMax = (int) (array_sum(array_column($results, 'max')) / $count);

        // Extraire les noms des méthodes utilisées
        $methods = array_map(fn($result) => $result->method, $results);

        // Déterminer la confiance globale
        $confidence = $this->determineGlobalConfidence($results);

        // Générer l'explication
        $explanation = $this->buildExplanation($company, $results, $avgMedian);

        // Compiler les détails de toutes les méthodes
        $details = array_map(fn($result) => $result->toArray(), $results);

        return new ValuationResult(
            min: $avgMin,
            median: $avgMedian,
            max: $avgMax,
            confidence: $confidence,
            methods: $methods,
            explanation: $explanation,
            details: $details
        );
    }

    /**
     * Détermine la confiance globale basée sur les résultats individuels
     */
    protected function determineGlobalConfidence(array $results): string
    {
        $confidences = array_map(fn($result) => $result->confidence, $results);

        // Si plusieurs méthodes avec confiance élevée
        $highCount = count(array_filter($confidences, fn($c) => $c === 'high'));
        $mediumCount = count(array_filter($confidences, fn($c) => $c === 'medium'));

        if ($highCount >= 2 || ($highCount >= 1 && $mediumCount >= 1)) {
            return 'high';
        }

        if ($highCount >= 1 || $mediumCount >= 1) {
            return 'medium';
        }

        return 'low';
    }

    /**
     * Génère une explication textuelle de la valorisation
     */
    protected function buildExplanation(Company $company, array $results, int $medianValue): string
    {
        $methodsUsed = implode(', ', array_map(fn($r) => $r->method, $results));
        $formattedValue = number_format($medianValue, 0, ',', ' ') . ' €';

        $explanation = "Valorisation estimée à {$formattedValue} basée sur {$methodsUsed}. ";

        // Ajouter contexte sur le statut
        $explanation .= match($company->health_status) {
            'liquidation' => 'Entreprise en liquidation judiciaire : valorisation réduite à 20% (valeur des actifs principalement). ',
            'judicial_recovery' => 'Entreprise en redressement judiciaire : valorisation réduite à 50% (potentiel de restructuration). ',
            'collective_procedure' => 'Entreprise en procédure collective : valorisation réduite à 65%. ',
            'in_difficulty' => 'Entreprise en difficulté : valorisation réduite à 75%. ',
            'healthy' => 'Entreprise saine : valorisation à 100%. ',
            default => 'Statut inconnu : valorisation prudente à 50%. ',
        };

        // Ajouter info sur les effectifs si méthode employés utilisée
        if ($company->effectifs > 0) {
            $explanation .= "L'entreprise compte {$company->effectifs} employés. ";
        }

        // Ajouter info financière si disponible
        $latestFinancial = $company->relationLoaded('financialData')
            ? $company->financialData->sortByDesc('fiscal_year_end')->first()
            : $company->financialData()->orderBy('fiscal_year_end', 'desc')->first();
        if ($latestFinancial && $latestFinancial->revenue > 0) {
            $ca = number_format($latestFinancial->revenue, 0, ',', ' ') . ' €';
            $explanation .= "Chiffre d'affaires : {$ca}. ";

            if ($latestFinancial->profit > 0) {
                $explanation .= "Entreprise bénéficiaire. ";
            } else {
                $explanation .= "Entreprise déficitaire. ";
            }
        }

        return trim($explanation);
    }

    /**
     * Vérifie si une valorisation peut être calculée pour une entreprise
     */
    public function canCalculate(Company $company): bool
    {
        foreach ($this->strategies as $strategy) {
            if ($strategy->isApplicable($company)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Retourne les méthodes applicables pour une entreprise
     */
    public function getApplicableMethods(Company $company): array
    {
        $applicable = [];

        foreach ($this->strategies as $strategy) {
            if ($strategy->isApplicable($company)) {
                $applicable[] = $strategy->getName();
            }
        }

        return $applicable;
    }
}
