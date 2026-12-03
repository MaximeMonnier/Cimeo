<?php

namespace App\Domaines\Scores\Regles;

/**
 * Ce que le barème reprise rend pour une cible : la note sur 100, son niveau, la confiance, le détail de chaque critère
 * (celui que l'écran de la fiche affiche) et un texte de recommandation.
 */
final readonly class NoteReprise
{
    /**
     * @param  array<string, array{score: int, max: int, details: string}>  $criteres  un critère par nom affiché
     */
    public function __construct(
        public int $score,
        public string $niveau,
        public string $confiance,
        public array $criteres,
        public string $recommandation,
    ) {}
}
