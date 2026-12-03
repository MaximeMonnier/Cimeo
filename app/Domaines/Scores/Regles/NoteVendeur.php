<?php

namespace App\Domaines\Scores\Regles;

/**
 * Ce que le barème rend pour une entreprise (`ScoreVendeur`) : la note sur 100, son niveau, la confiance, le
 * détail de chaque signal lu et un texte de recommandation.
 */
final readonly class NoteVendeur
{
    /**
     * @param  array<string, array{score: int, max: int, label: string, details: string}>  $details  un signal par clé, ceux sortis du barème avec `max` à 0
     */
    public function __construct(
        public int $score,
        public string $niveau,
        public string $confiance,
        public array $details,
        public string $recommandation,
    ) {}
}
