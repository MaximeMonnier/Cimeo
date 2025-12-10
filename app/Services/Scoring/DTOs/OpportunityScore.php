<?php

namespace App\Services\Scoring\DTOs;

class OpportunityScore
{
    public function __construct(
        public int $score,              // Score final 0-100
        public string $level,           // excellent, good, medium, low
        public string $confidence,      // high, medium, low
        public array $criteria,         // Détails de chaque critère
        public string $recommendation   // Recommandation textuelle
    ) {}

    public function toArray(): array
    {
        return [
            'score' => $this->score,
            'level' => $this->level,
            'confidence' => $this->confidence,
            'criteria' => $this->criteria,
            'recommendation' => $this->recommendation,
        ];
    }
}
