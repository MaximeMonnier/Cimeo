<?php

namespace App\Services\Scoring\Criteria;

use App\Models\Company;
use Carbon\Carbon;

class TimelineCriterion implements CriterionInterface
{
    public function getName(): string
    {
        return 'Fraîcheur de la procédure';
    }

    public function evaluate(Company $company): array
    {
        // Prendre le dernier événement de la timeline
        $latestEvent = $company->procedureTimeline()
            ->orderBy('event_date', 'desc')
            ->first();

        if (!$latestEvent) {
            // Pas de timeline → essayer procedure_date de la company
            if ($company->procedure_date) {
                return $this->scoreByDate($company->procedure_date);
            }

            return [
                'score' => 5,
                'max' => 15,
                'details' => 'Aucune timeline disponible',
            ];
        }

        return $this->scoreByDate($latestEvent->event_date);
    }

    protected function scoreByDate(string|null $date): array
    {
        if (empty($date)) {
            return ['score' => 5, 'max' => 15, 'details' => 'Date de procédure non renseignée'];
        }

        $eventDate = Carbon::parse($date);
        $monthsSince = $eventDate->diffInMonths(now());

        // Plus c'est récent, mieux c'est (procédure fraîche)
        [$score, $label] = match (true) {
            $monthsSince < 3 => [15, 'Très récente (< 3 mois) ⭐'],
            $monthsSince < 6 => [14, 'Récente (< 6 mois)'],
            $monthsSince < 12 => [12, 'Moins d\'un an'],
            $monthsSince < 18 => [10, '1-1.5 ans'],
            $monthsSince < 24 => [8, '1.5-2 ans'],
            $monthsSince < 36 => [6, '2-3 ans'],
            default => [4, 'Ancienne (3+ ans)'],
        };

        return [
            'score' => $score,
            'max' => 15,
            'details' => "Dernier événement il y a {$monthsSince} mois - {$label}",
        ];
    }
}
