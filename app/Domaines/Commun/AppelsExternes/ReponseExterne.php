<?php

namespace App\Domaines\Commun\AppelsExternes;

/**
 * Réponse contrôlée d'un service extérieur : trouvée (corps de la forme attendue) ou introuvable.
 */
final readonly class ReponseExterne
{
    /**
     * @param  array<array-key, mixed>  $corps
     */
    public function __construct(
        public int $statut,
        public array $corps,
        public bool $introuvable,
    ) {}
}
