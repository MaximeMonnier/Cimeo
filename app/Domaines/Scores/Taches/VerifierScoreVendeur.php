<?php

namespace App\Domaines\Scores\Taches;

use App\Domaines\Scores\Ecriture\PopulationALaDate;
use App\Domaines\Scores\Regles\EntrepriseALaDate;
use App\Domaines\Scores\Regles\ScoreVendeur;
use App\Domaines\Scores\Regles\VerificationDuScoreVendeur;
use App\Models\Vente;
use Carbon\CarbonImmutable;

/**
 * Vérifie sur le passé que les mieux notés par le barème sont bien ceux qui ont vendu ensuite (ADR-016) : prend la
 * population vendeur au jour lu, la note avec `ScoreVendeur`, et rend, pour les 1 %, 5 % et 10 % les mieux notés et
 * pour chaque niveau, la part des vendues dans les 24 mois qui suivent, comparée à celle de la population. Un
 * résultat avec les trois preuves, un autre avec presse et tribunal seuls. Sans bonus d'annonce : `listings` ne
 * garde que les annonces présentes, aucune n'est connue à un jour passé.
 */
final class VerifierScoreVendeur extends MesureSurLePasse
{
    protected $signature = 'scores:verifier-vendeur {--au= : jour lu, AAAA-MM-JJ ; par défaut le jour qui précède de 24 mois aujourd\'hui}';

    protected $description = 'Vérifie, sur un jour passé, la part des mieux notés qui ont vendu dans les 24 mois qui suivent';

    protected function executer(): void
    {
        $au = $this->jourLu();

        if ($au === null) {
            return;
        }

        $fin = $this->finDeLHorizon($au);
        $toutes = new VerificationDuScoreVendeur;
        $presseEtTribunal = new VerificationDuScoreVendeur;

        $this->parcourirLaPopulation($au, fn (array $population) => $this->verifierLot($population, $au, $toutes, $presseEtTribunal));

        $this->line("Vérification au {$au->toDateString()}, ventes publiées jusqu'au {$fin->toDateString()}, barème version ".ScoreVendeur::VERSION);
        $this->afficherLesCandidats('la population notée et les niveaux suivent.');
        $this->line('Limites (ADR-016, « Mesure sur le passé ») : notes sans le bonus d\'annonce, non mesurable sur le passé ; mêmes limites de population que `scores:mesurer-signaux` (radiées depuis absentes, exercices datés par leur clôture, historique des tranches tenu depuis fin novembre 2026). Les mieux notés se prennent avec toute l\'égalité à la note limite : la part prise est dite à chaque ligne.');
        $this->afficher('toutes les preuves (presse, tribunal, fonds)', $toutes);
        $this->afficher('presse et tribunal seuls', $presseEtTribunal);
    }

    /**
     * @param  array<string, EntrepriseALaDate>  $population
     */
    private function verifierLot(array $population, CarbonImmutable $au, VerificationDuScoreVendeur $toutes, VerificationDuScoreVendeur $presseEtTribunal): void
    {
        $ventes = PopulationALaDate::ventesSuivantes(array_keys($population), $au);

        foreach ($population as $siren => $entreprise) {
            $preuves = $ventes[$siren] ?? [];
            $note = ScoreVendeur::noter($entreprise);

            $toutes->ajouter($note->score, $note->niveau, $preuves !== []);
            $presseEtTribunal->ajouter($note->score, $note->niveau, array_intersect($preuves, [Vente::PRESSE, Vente::TRIBUNAL]) !== []);
            $this->traite();
        }
    }

    private function afficher(string $titre, VerificationDuScoreVendeur $verification): void
    {
        $this->line('');
        $this->line("== {$titre}");
        $this->line(implode("\t", ['groupe', 'note minimale', 'entreprises', 'part de la population %', 'vendues', 'taux %', 'rapport a la population']));

        foreach ($verification->lignes() as $ligne) {
            $this->line(implode("\t", [
                $ligne['groupe'],
                $ligne['note_minimale'] ?? '-',
                $ligne['porteurs'],
                $ligne['part'] === null ? '-' : sprintf('%.2f', $ligne['part'] * 100),
                $ligne['vendues'],
                $ligne['taux'] === null ? '-' : sprintf('%.2f', $ligne['taux'] * 100),
                $ligne['rapport'] === null ? '-' : sprintf('%.2f', $ligne['rapport']),
            ]));
        }
    }
}
