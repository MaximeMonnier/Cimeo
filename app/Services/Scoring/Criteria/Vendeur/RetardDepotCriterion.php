<?php

namespace App\Services\Scoring\Criteria\Vendeur;

use Illuminate\Support\Facades\DB;

class RetardDepotCriterion implements VendeurCriterionInterface
{
    use IsBaseCriterion;

    public function getName(): string
    {
        return 'retard_depot';
    }

    public function evaluate(array $data): array
    {
        $companyId = isset($data['company_id']) ? (int) $data['company_id'] : null;

        if (! $companyId) {
            return ['score' => 0, 'max' => 15, 'details' => 'Données comptables indisponibles (entreprise non identifiée)'];
        }

        $lastFiscalYear = DB::table('financial_data')
            ->where('company_id', $companyId)
            ->max('fiscal_year');

        if (! $lastFiscalYear) {
            return ['score' => 0, 'max' => 15, 'details' => 'Aucune donnée comptable disponible'];
        }

        // Mois écoulés depuis la fin de l'exercice (31 déc. de l'année fiscale)
        $currentYear    = (int) date('Y');
        $currentMonth   = (int) date('m');
        $monthsSinceEnd = max(0, ($currentYear - (int) $lastFiscalYear) * 12 + $currentMonth - 12);

        // Délai réglementaire de dépôt : ~12 mois (marges conventionnelles incluses)
        $delayMonths = max(0, $monthsSinceEnd - 12);

        if ($delayMonths >= 24) {
            return ['score' => 15, 'max' => 15, 'details' => "Retard important : dernier exercice {$lastFiscalYear} — {$delayMonths} mois de retard estimé"];
        }

        if ($delayMonths >= 18) {
            return ['score' => 10, 'max' => 15, 'details' => "Retard notable : dernier exercice {$lastFiscalYear} — {$delayMonths} mois de retard estimé"];
        }

        if ($delayMonths >= 12) {
            return ['score' => 5, 'max' => 15, 'details' => "Léger retard : dernier exercice {$lastFiscalYear} — {$delayMonths} mois de retard estimé"];
        }

        return ['score' => 0, 'max' => 15, 'details' => "Comptabilité à jour : dernier exercice {$lastFiscalYear}"];
    }
}
