<?php

namespace App\Domaines\Scores\Regles\Valorisation;

/**
 * Le résultat de la valorisation d'une entreprise : une fourchette, sa base, sa confiance et son explication.
 * Une entreprise sans aucune base est « non estimable » : bornes vides, `Valorisation::AUCUNE`.
 */
final readonly class Estimation
{
    /**
     * @param  list<string>  $methodes  noms des méthodes utilisées, vide sans base
     * @param  array<string, mixed>  $details  ce qui a servi au calcul, sans date du jour
     */
    public function __construct(
        public string $base,
        public ?int $min,
        public ?int $mediane,
        public ?int $max,
        public string $confiance,
        public array $methodes,
        public string $explication,
        public array $details,
    ) {}

    public static function nonEstimable(): self
    {
        return new self(Valorisation::AUCUNE, null, null, null, 'low', [], 'Non estimable : ni comptes ni effectif connus.', []);
    }

    public function estimable(): bool
    {
        return $this->base !== Valorisation::AUCUNE;
    }
}
