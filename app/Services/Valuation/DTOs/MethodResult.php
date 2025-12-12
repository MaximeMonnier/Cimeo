<?php

namespace App\Services\Valuation\DTOs;

/**
 * DTO pour le résultat d'une méthode de valorisation
 */
class MethodResult
{
    public function __construct(
        public readonly string $method,
        public readonly int $min,
        public readonly int $median,
        public readonly int $max,
        public readonly string $confidence,
        public readonly array $details = []
    ) {}

    public function toArray(): array
    {
        return [
            'method' => $this->method,
            'min' => $this->min,
            'median' => $this->median,
            'max' => $this->max,
            'confidence' => $this->confidence,
            'details' => $this->details,
        ];
    }
}
