<?php

namespace App\Domaines\Scores\Regles;

use App\Domaines\Procedures\Regles\Etat;
use App\Domaines\Scores\Regles\Signaux\Modification;
use App\Models\CompanyOfficer;
use App\Models\FinancialData;
use Carbon\CarbonInterface;

/**
 * Ce que l'on sait d'une entreprise à une date, sans aucune donnée datée après elle : les signaux
 * (ADR-016) et ce qui décide de son entrée parmi les vendeurs.
 */
final readonly class EntrepriseALaDate
{
    /**
     * @param  list<CarbonInterface>  $ventes  dates des ventes publiées au plus tard à cette date
     * @param  list<Modification>  $modifications  celles publiées dans les 24 mois qui précèdent cette date
     */
    public function __construct(
        public string $siren,
        public bool $enActivite,
        public ?string $procedureEtat,
        public ?string $procedureType,
        public bool $societeDeDetention,
        public ?string $tranche,
        public ?bool $baisseDEffectif,
        public ?int $chiffreAffaires,
        public ?int $resultat,
        public ?int $age,
        public int $changementsDeDirection,
        public ?int $retardDeDepotEnMois,
        public ?int $anciennete,
        public ?string $famille,
        public bool $dissolutionAmiable,
        public bool $changementDeCapital,
        public bool $changementDeSiege,
        public array $ventes,
        public array $modifications = [],
        public ?CompanyOfficer $dirigeantPrincipal = null,
        public ?FinancialData $dernierExercice = null,
    ) {}

    public function enProcedure(): bool
    {
        return $this->procedureEtat === Etat::EN_COURS;
    }
}
