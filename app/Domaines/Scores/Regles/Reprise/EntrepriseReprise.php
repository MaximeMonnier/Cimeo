<?php

namespace App\Domaines\Scores\Regles\Reprise;

use Carbon\CarbonInterface;

/**
 * Ce que le score reprise lit d'une cible : son secteur, sa santé, sa tranche d'effectif, la date de son dernier
 * événement de procédure et les raisons de ses difficultés. Rien d'autre : la règle ne lit pas la base.
 */
final readonly class EntrepriseReprise
{
    /**
     * @param  string|null  $tranche  `companies.tranche_effectif` : le code INSEE (ADR-015), vide quand il est inconnu
     * @param  CarbonInterface|null  $dernierEvenement  le dernier événement de `procedure_timeline`, à défaut `procedure_date`
     * @param  bool  $timeline  la timeline de la procédure a au moins un événement
     * @param  int  $raisons  raisons de difficulté identifiées
     * @param  int  $raisonsGraves  parmi elles, celles que le barème juge graves
     * @param  bool  $aDesComptes  l'entreprise a au moins un exercice dans `financial_data`
     */
    public function __construct(
        public ?string $codeNaf,
        public ?string $sante,
        public ?string $tranche,
        public ?CarbonInterface $dernierEvenement,
        public bool $timeline,
        public int $raisons,
        public int $raisonsGraves,
        public bool $aDesComptes,
    ) {}
}
