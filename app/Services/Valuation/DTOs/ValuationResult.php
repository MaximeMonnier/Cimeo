<?php

namespace App\Services\Valuation\DTOs;

/**
 * DTO pour le résultat global de valorisation
 */
class ValuationResult
{
    public function __construct(
        public readonly int $min,
        public readonly int $median,
        public readonly int $max,
        public readonly string $confidence,
        public readonly array $methods,
        public readonly string $explanation,
        public readonly array $details = []
    ) {}

    public function toArray(): array
    {
        return [
            'valuation_min' => $this->min,
            'valuation_median' => $this->median,
            'valuation_max' => $this->max,
            'confidence' => $this->confidence,
            'methods_used' => $this->methods,
            'explanation' => $this->explanation,
            'details' => $this->details,
            'calculated_at' => now(),
        ];
    }

    /**
     * Formate la valorisation pour affichage
     */
    public function format(): string
    {
        return sprintf(
            '%s - %s - %s',
            $this->formatCurrency($this->min),
            $this->formatCurrency($this->median),
            $this->formatCurrency($this->max)
        );
    }

    private function formatCurrency(int $amount): string
    {
        return number_format($amount, 0, ',', ' ') . ' €';
    }
}
