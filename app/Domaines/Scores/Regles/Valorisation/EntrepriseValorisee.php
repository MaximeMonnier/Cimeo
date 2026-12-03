<?php

namespace App\Domaines\Scores\Regles\Valorisation;

use App\Models\FinancialData;

/**
 * Ce que la valorisation lit d'une entreprise : son secteur, sa santé, sa tranche d'effectif, ses raisons de difficulté et
 * ses exercices. Rien d'autre : la règle ne lit pas la base.
 */
final readonly class EntrepriseValorisee
{
    /**
     * @param  string|null  $tranche  le code INSEE de la tranche d'effectif (ADR-015), vide quand il est inconnu
     * @param  int  $raisons  raisons de difficulté identifiées
     * @param  iterable<FinancialData>  $exercices  les exercices connus, dans n'importe quel ordre
     */
    public function __construct(
        public ?string $codeNaf,
        public ?string $sante,
        public ?string $tranche,
        public int $raisons,
        public iterable $exercices,
    ) {}
}
