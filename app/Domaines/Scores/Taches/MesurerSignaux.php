<?php

namespace App\Domaines\Scores\Taches;

use App\Domaines\Scores\Ecriture\PopulationALaDate;
use App\Domaines\Scores\Regles\EntrepriseALaDate;
use App\Domaines\Scores\Regles\Signaux\MesureDesSignaux;
use App\Domaines\Scores\Regles\Signaux\Paliers;
use App\Models\Vente;
use Carbon\CarbonImmutable;

/**
 * Mesure, sur le passé, quels signaux annonçaient une vente (ADR-016) : prend la population vendeur au
 * jour lu, lit chaque signal à ce jour, compte les ventes publiées dans les 24 mois qui suivent, et rend
 * pour chaque signal et chaque palier le nombre de porteurs, celui des vendues, le taux de vente et son
 * rapport à celui de la population. Un résultat avec les trois preuves, un autre avec presse et tribunal
 * seuls.
 */
final class MesurerSignaux extends MesureSurLePasse
{
    protected $signature = 'scores:mesurer-signaux {--au= : jour lu, AAAA-MM-JJ ; par défaut le jour qui précède de 24 mois aujourd\'hui}';

    protected $description = 'Mesure, par signal, le taux de vente dans les 24 mois qui suivent un jour passé';

    protected function executer(): void
    {
        $au = $this->jourLu();

        if ($au === null) {
            return;
        }

        $fin = $this->finDeLHorizon($au);
        $toutes = new MesureDesSignaux;
        $presseEtTribunal = new MesureDesSignaux;

        $this->parcourirLaPopulation($au, fn (array $population) => $this->mesurerLot($population, $au, $toutes, $presseEtTribunal));

        $this->line("Mesure au {$au->toDateString()}, ventes publiées jusqu'au {$fin->toDateString()}");
        $this->afficherLesCandidats('la population et les paliers « inconnu » de chaque signal suivent.');
        $this->line('Limites (ADR-016, « Mesure sur le passé ») : entreprises radiées depuis absentes sauf si `companies` les connaît ; exercices de `financial_data` datés par leur clôture, non par leur dépôt ; sans tranche d\'effectif à la date, une entreprise n\'entre que par son chiffre d\'affaires (historique des tranches tenu depuis fin novembre 2026).');
        $this->afficher('toutes les preuves (presse, tribunal, fonds)', $toutes);
        $this->afficher('presse et tribunal seuls', $presseEtTribunal);
    }

    /**
     * @param  array<string, EntrepriseALaDate>  $population
     */
    private function mesurerLot(array $population, CarbonImmutable $au, MesureDesSignaux $toutes, MesureDesSignaux $presseEtTribunal): void
    {
        $ventes = PopulationALaDate::ventesSuivantes(array_keys($population), $au);

        foreach ($population as $siren => $entreprise) {
            $preuves = $ventes[$siren] ?? [];
            $paliers = Paliers::de($entreprise);

            $toutes->ajouter($paliers, $preuves !== []);
            $presseEtTribunal->ajouter($paliers, array_intersect($preuves, [Vente::PRESSE, Vente::TRIBUNAL]) !== []);
            $this->traite();
        }
    }

    private function afficher(string $titre, MesureDesSignaux $mesure): void
    {
        $this->line('');
        $this->line("== {$titre}");
        $this->line(implode("\t", ['signal', 'palier', 'porteurs', 'vendues', 'taux %', 'rapport a la population']));

        foreach ($mesure->lignes() as $ligne) {
            $this->line(implode("\t", [
                $ligne['signal'],
                $ligne['palier'],
                $ligne['porteurs'],
                $ligne['vendues'],
                $ligne['taux'] === null ? '-' : sprintf('%.2f', $ligne['taux'] * 100),
                $ligne['rapport'] === null ? '-' : sprintf('%.2f', $ligne['rapport']),
            ]));
        }
    }
}
