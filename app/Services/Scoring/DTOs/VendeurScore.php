<?php

namespace App\Services\Scoring\DTOs;

class VendeurScore
{
    public function __construct(
        public readonly int $score,
        public readonly string $level,
        public readonly string $confidence,
        public readonly array $criteria,
        public readonly string $recommendation,
    ) {}

    public function toArray(): array
    {
        return [
            'score'          => $this->score,
            'level'          => $this->level,
            'confidence'     => $this->confidence,
            'criteria'       => $this->criteria,
            'recommendation' => $this->recommendation,
        ];
    }
}
