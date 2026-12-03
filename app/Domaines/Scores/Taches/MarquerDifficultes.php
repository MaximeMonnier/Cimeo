<?php

namespace App\Domaines\Scores\Taches;

use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Scores\Ecriture\Difficultes;
use App\Domaines\Scores\Regles\JourDuCalcul;
use App\Models\Company;
use Illuminate\Database\Eloquent\Collection;

/**
 * Écrit `companies.health_status`, la marque « fragile », pour chaque entreprise dont la marque change (ADR-016) :
 * parcours par clé, repris où il s'est arrêté ; un passage fini repart du début au suivant, pour qu'un exercice publié
 * ou une procédure qualifiée depuis change la marque.
 */
final class MarquerDifficultes extends Tache
{
    private const TAILLE_LOT = 1000;

    private int $ecrites = 0;

    protected $signature = 'scores:marquer-difficultes';

    protected $description = 'Écrit la marque « fragile » (health_status) de chaque entreprise, d\'après sa procédure et son dernier exercice';

    public function chaine(): ?string
    {
        return 'nuit';
    }

    /**
     * Après la qualification, qui écrit l'état de procédure, et le rattachement des comptes, qui donne le dernier
     * exercice.
     *
     * @return list<string>
     */
    public function apres(): array
    {
        return ['procedures:qualifier-entreprises', 'comptes:rattacher'];
    }

    protected function executer(): void
    {
        $au = JourDuCalcul::aujourdhui();
        $this->ecrites = 0;

        $this->parcourirParCle(Company::query()->select(Difficultes::COLONNES), self::TAILLE_LOT, function (Collection $lignes) use ($au): void {
            /** @var Collection<int, Company> $lignes */
            $this->ecrites += Difficultes::marquer($lignes, $au);
            $this->traite($lignes->count());
        });

        $this->line("marques écrites : {$this->ecrites}");
    }
}
