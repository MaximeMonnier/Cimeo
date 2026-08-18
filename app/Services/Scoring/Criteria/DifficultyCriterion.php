<?php

namespace App\Services\Scoring\Criteria;

use App\Models\Company;

class DifficultyCriterion implements CriterionInterface
{
    public function getName(): string
    {
        return 'Gravité des difficultés';
    }

    public function evaluate(Company $company): array
    {
        $reasonsCount = $company->difficultyReasons()->count();

        // Moins de raisons = mieux
        [$score, $label] = match (true) {
            $reasonsCount === 0 => [10, 'Aucune raison identifiée'],
            $reasonsCount === 1 => [9, '1 raison identifiée'],
            $reasonsCount === 2 => [7, '2 raisons identifiées'],
            $reasonsCount === 3 => [5, '3 raisons identifiées ⚠️'],
            $reasonsCount >= 4 && $reasonsCount <= 5 => [3, '4-5 raisons ⚠️⚠️'],
            default => [2, '6+ raisons ⚠️⚠️⚠️ (Très complexe)'],
        };

        // Analyser la gravité des raisons
        // ⚠️ `fraud` et `management_failure` étaient des branches mortes : absents de l'enum
        //    `difficulty_reasons.reason`, ils ne pouvaient matcher aucune ligne. Les seules
        //    raisons présentes en base sont `insolvency`, `liquidity_crisis` et `debt_burden`
        //    (§8.5) — élargir la gravité aux deux dernières est une décision produit.
        $highSeverityReasons = $company->difficultyReasons()
            ->whereIn('reason', ['insolvency'])
            ->count();

        if ($highSeverityReasons > 0) {
            $score = max(2, $score - ($highSeverityReasons * 2)); // Pénalité pour raisons graves
            $label .= " dont {$highSeverityReasons} grave(s)";
        }

        return [
            'score' => $score,
            'max' => 10,
            'details' => "{$reasonsCount} raison(s) - {$label}",
        ];
    }
}
