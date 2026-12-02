<?php

namespace App\Domaines\Scores\Taches;

use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Scores\Ecriture\LectureSignaux;
use App\Domaines\Scores\Ecriture\PopulationALaDate;
use App\Domaines\Scores\Regles\PopulationVendeur;
use App\Domaines\Scores\Regles\Signaux\MesureDesSignaux;
use App\Domaines\Scores\Regles\Signaux\Paliers;
use App\Models\Vente;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Mesure, sur le passé, quels signaux annonçaient une vente (ADR-016) : prend la population vendeur au
 * jour lu, lit chaque signal à ce jour, compte les ventes publiées dans les 24 mois qui suivent, et rend
 * pour chaque signal et chaque palier le nombre de porteurs, celui des vendues, le taux de vente et son
 * rapport à celui de la population. Un résultat avec les trois preuves, un autre avec presse et tribunal
 * seuls. Écrit sur la sortie standard, rien en base ; lancée en production par l'utilisateur, hors de
 * toute chaîne.
 */
final class MesurerSignaux extends Tache
{
    private const TAILLE_LOT = 1000;

    private const FUSEAU = 'Europe/Paris';

    /** @var array<string, int> motif d'exclusion de la population → nombre de candidats écartés */
    private array $exclus = [];

    protected $signature = 'scores:mesurer-signaux {--au= : jour lu, AAAA-MM-JJ ; par défaut le jour qui précède de 24 mois aujourd\'hui}';

    protected $description = 'Mesure, par signal, le taux de vente dans les 24 mois qui suivent un jour passé';

    protected function executer(): void
    {
        $au = $this->jourLu();

        if ($au === null) {
            return;
        }

        $fin = $au->addMonths(PopulationALaDate::HORIZON_EN_MOIS);

        if ($fin->isAfter(CarbonImmutable::now(self::FUSEAU))) {
            $this->warn("L'horizon court jusqu'au {$fin->toDateString()}, après aujourd'hui : les ventes à venir ne sont pas comptées.");
        }

        $toutes = new MesureDesSignaux;
        $presseEtTribunal = new MesureDesSignaux;
        $lus = 0;
        $this->exclus = [];

        foreach (PopulationALaDate::candidats($au) as $candidats) {
            $candidats->chunkById(self::TAILLE_LOT, function (Collection $lignes) use ($au, $toutes, $presseEtTribunal, &$lus): void {
                /** @var Collection<int, Model> $lignes */
                $lus += $lignes->count();
                $this->mesurerLot($lignes->pluck('siren')->all(), $au, $toutes, $presseEtTribunal);
            });
        }

        $this->line("Mesure au {$au->toDateString()}, ventes publiées jusqu'au {$fin->toDateString()}");
        $this->line("Candidats lus : {$lus} ; la population et les paliers « inconnu » de chaque signal suivent.");
        ksort($this->exclus);
        $this->line('Exclus par motif : '.($this->exclus === [] ? 'aucun' : implode(', ', array_map(
            fn (string $motif, int $nombre): string => "{$motif} {$nombre}",
            array_keys($this->exclus),
            $this->exclus,
        ))));
        $this->line('Limites (ADR-016, « Mesure sur le passé ») : entreprises radiées depuis absentes sauf si `companies` les connaît ; exercices de `financial_data` datés par leur clôture, non par leur dépôt ; sans tranche d\'effectif à la date, une entreprise n\'entre que par son chiffre d\'affaires (historique des tranches tenu depuis fin novembre 2026).');
        $this->afficher('toutes les preuves (presse, tribunal, fonds)', $toutes);
        $this->afficher('presse et tribunal seuls', $presseEtTribunal);
    }

    /**
     * @param  list<string>  $sirens
     */
    private function mesurerLot(array $sirens, CarbonImmutable $au, MesureDesSignaux $toutes, MesureDesSignaux $presseEtTribunal): void
    {
        $population = [];

        foreach (LectureSignaux::lire($sirens, $au) as $siren => $entreprise) {
            $motif = PopulationVendeur::exclusion(
                $entreprise->enActivite,
                $entreprise->tranche,
                $entreprise->chiffreAffaires,
                $entreprise->enProcedure(),
                $entreprise->societeDeDetention,
                $entreprise->ventes,
                $au,
            );

            if ($motif === null) {
                $population[$siren] = $entreprise;
            } else {
                $this->exclus[$motif] = ($this->exclus[$motif] ?? 0) + 1;
            }
        }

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

    /**
     * Le jour lu, à minuit dans le fuseau de l'application, comme les dates lues en base (naissances,
     * créations, mandats) : à minuit de Paris, un anniversaire tomberait la veille en UTC. Le fuseau de
     * Paris ne sert qu'à savoir quel jour on est.
     */
    private function jourLu(): ?CarbonImmutable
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
}
