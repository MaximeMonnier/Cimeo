<?php

namespace App\Services\Valuation;

use App\Models\Company;
use App\Services\NafService;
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

    public function __construct(NafService $naf)
    {
        // Enregistrer toutes les stratégies disponibles
        // L'ordre détermine la priorité en cas de conflit
        $this->strategies = [
            new RevenueMultipleMethod($naf),    // Priorité 1: Multiple de CA (si données financières)
            new PatrimonialMethod($naf),         // Priorité 2: Actif net (si bilan complet)
            new EmployeeMultipleMethod($naf),    // Priorité 3: Effectifs (toujours applicable)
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

        // Bonus marchés publics actifs (revenus contractualisés récurrents)
        $contractBonus = $this->computePublicContractsBonus($company);
        if ($contractBonus > 1.0) {
            $avgMin    = (int) ($avgMin    * $contractBonus);
            $avgMedian = (int) ($avgMedian * $contractBonus);
            $avgMax    = (int) ($avgMax    * $contractBonus);
        }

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

    /**
     * Calcule le multiplicateur de bonus lié aux marchés publics actifs (DECP).
     *
     * Un contrat public actif = revenus futurs contractualisés garantis.
     * La valeur totale des contrats actifs (date_fin_estimee >= today, attribution initiale)
     * est utilisée pour corriger à la hausse la valorisation de base.
     *
     * Paliers :
     *   ≥ 1 000 000 € → +30 %
     *   ≥   500 000 € → +20 %
     *   ≥   100 000 € → +10 %
     *   >         0 € → + 5 %
     */
    protected function computePublicContractsBonus(Company $company): float
    {
        $totalActif = (float) $company->publicContracts()
            ->where('modification_id', 0)
            ->where(function ($q) {
                $q->whereNull('date_fin_estimee')
                  ->orWhere('date_fin_estimee', '>=', now()->toDateString());
            })
            ->sum('montant');

        return match (true) {
            $totalActif >= 1_000_000 => 1.30,
            $totalActif >= 500_000   => 1.20,
            $totalActif >= 100_000   => 1.10,
            $totalActif > 0          => 1.05,
            default                  => 1.0,
        };
    }

}

