<?php

namespace App\Domaines\Scores\Taches;

use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Scores\Ecriture\PopulationALaDate;
use App\Domaines\Scores\Regles\EntrepriseALaDate;
use Carbon\CarbonImmutable;
use Closure;

/**
 * Ce que partagent les mesures sur le passé (`scores:mesurer-signaux`, `scores:verifier-vendeur`, ADR-016) : un jour
 * lu (`--au`), la population vendeur de ce jour parcourue par lots de clés, l'horizon de 24 mois qui suit, le compte
 * des exclus par motif. Elles écrivent sur la sortie standard, rien en base ; lancées en production par
 * l'utilisateur, hors de toute chaîne.
 */
abstract class MesureSurLePasse extends Tache
{
    private const TAILLE_LOT = 1000;

    private const FUSEAU = 'Europe/Paris';

    /** @var array<string, int> motif d'exclusion de la population → nombre de candidats écartés */
    private array $exclus = [];

    private int $lus = 0;

    /**
     * Le jour lu, à minuit dans le fuseau de l'application, comme les dates lues en base (naissances,
     * créations, mandats) : à minuit de Paris, un anniversaire tomberait la veille en UTC. Le fuseau de
     * Paris ne sert qu'à savoir quel jour on est.
     */
    protected function jourLu(): ?CarbonImmutable
    {
        $saisi = $this->option('au');

        if ($saisi === null) {
            return CarbonImmutable::parse(CarbonImmutable::now(self::FUSEAU)->subMonths(PopulationALaDate::HORIZON_EN_MOIS)->toDateString());
        }

        $jour = is_string($saisi) ? CarbonImmutable::createFromFormat('!Y-m-d', $saisi) : false;

        if ($jour === false || $jour->toDateString() !== $saisi) {
            $this->echec('--au doit être un jour au format AAAA-MM-JJ');

            return null;
        }

        return $jour;
    }

    /**
     * Le dernier jour des ventes comptées ; un horizon qui dépasse aujourd'hui est signalé.
     */
    protected function finDeLHorizon(CarbonImmutable $au): CarbonImmutable
    {
        $fin = $au->addMonths(PopulationALaDate::HORIZON_EN_MOIS);

        if ($fin->isAfter(CarbonImmutable::now(self::FUSEAU))) {
            $this->warn("L'horizon court jusqu'au {$fin->toDateString()}, après aujourd'hui : les ventes à venir ne sont pas comptées.");
        }

        return $fin;
    }

    /**
     * Parcourt les candidats du jour lu, par lots, et rend à `$lot` la population de chacun.
     *
     * @param  Closure(array<string, EntrepriseALaDate>): void  $lot
     */
    protected function parcourirLaPopulation(CarbonImmutable $au, Closure $lot): void
    {
        $this->exclus = [];
        $this->lus = 0;

        PopulationALaDate::parcourir($au, self::TAILLE_LOT, function (array $sirens) use ($au, $lot): void {
            $this->lus += count($sirens);
            [$population, $exclus] = PopulationALaDate::membres($sirens, $au);

            foreach ($exclus as $motif => $nombre) {
                $this->exclus[$motif] = ($this->exclus[$motif] ?? 0) + $nombre;
            }

            $lot($population);
        });
    }

    /**
     * Les candidats lus et les exclus par motif du dernier parcours.
     */
    protected function afficherLesCandidats(string $suite): void
    {
        $this->line("Candidats lus : {$this->lus} ; {$suite}");
        ksort($this->exclus);
        $this->line('Exclus par motif : '.($this->exclus === [] ? 'aucun' : implode(', ', array_map(
            fn (string $motif, int $nombre): string => "{$motif} {$nombre}",
            array_keys($this->exclus),
            $this->exclus,
        ))));
    }
}
