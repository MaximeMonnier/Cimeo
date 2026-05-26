<?php

namespace App\Services\Scoring\Criteria\Vendeur;

class TypeSignauxCriterion implements VendeurCriterionInterface
{
    use IsBaseCriterion;

    public function getName(): string
    {
        return 'type_signaux';
    }

    public function evaluate(array $data): array
    {
        $typesStr = $data['types_signaux'] ?? '';
        $types    = array_filter(explode(',', (string) $typesStr));
        $types    = array_unique($types);

        if (empty($types)) {
            return ['score' => 0, 'max' => 20, 'details' => 'Types de signaux inconnus'];
        }

        $score   = 0;
        $matched = [];

        // Direction = signal le plus fort (cession de pouvoir)
        if (in_array('direction', $types, true)) {
            $score   += 12;
            $matched[] = 'changement de direction';
        }

        // Capital = transfert de propriété
        if (in_array('capital', $types, true)) {
            $score   += 8;
            $matched[] = 'modification du capital';
        }

        // Siège = signe de restructuration
        if (in_array('siege', $types, true)) {
            $score   += 4;
            $matched[] = 'transfert de siège';
        }

        // Activité = recentrage ou préparation
        if (in_array('activite', $types, true)) {
            $score   += 3;
            $matched[] = "modification d'activité";
        }

        $score = min($score, 20);

        if (empty($matched)) {
            return ['score' => 2, 'max' => 20, 'details' => 'Signaux de type autre uniquement'];
        }

        $detail = 'Signaux : ' . implode(', ', $matched);

        return ['score' => $score, 'max' => 20, 'details' => $detail];
    }
}
