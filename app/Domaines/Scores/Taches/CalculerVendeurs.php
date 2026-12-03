<?php

namespace App\Domaines\Scores\Taches;

use App\Domaines\Commun\Taches\PositionEnPhases;
use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Scores\Ecriture\PopulationALaDate;
use App\Domaines\Scores\Ecriture\Vendeurs;
use App\Domaines\Scores\Regles\JourDuCalcul;
use App\Models\VendeurPotentiel;
use App\Models\VendeurScore;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Écrit `vendeur_potentiels` et `vendeur_scores` : la population vendeur du jour (`PopulationVendeur`), chacune notée
 * par le barème (`ScoreVendeur`), les sociétés de détention marquées sans note (ADR-016). Une ligne dont l'empreinte
 * n'a pas changé n'est pas réécrite ; un SIREN sorti de la population est retiré des deux tables.
 *
 * Quatre phases, chacune parcourue par clé, position `<phase>:<clé>` : les unités du stock SIRENE, les entreprises
 * fermées plus tard, puis deux retraits, celui des lignes dont le SIREN n'est plus candidat et celui des scores sans
 * vendeur (reliquats de l'ancien calcul).
 */
final class CalculerVendeurs extends Tache
{
    use PositionEnPhases;

    private const TAILLE_LOT = 1000;

    private const STOCK = 'stock';

    private const FERMEES = 'fermees';

    private const SORTIS = 'sortis';

    private const SCORES_SANS_VENDEUR = 'scores_sans_vendeur';

    private int $ecrites = 0;

    private int $retirees = 0;

    private int $scoresRetires = 0;

    protected $signature = 'scores:calculer-vendeurs';

    protected $description = 'Calcule la population vendeur et la note de chaque vendeur, et retire ceux qui n\'en sont plus';

    public function chaine(): ?string
    {
        return 'nuit';
    }

    /**
     * Après le score reprise et la valorisation, que la ligne du vendeur recopie, et les dirigeants, qu'elle lit.
     *
     * @return list<string>
     */
    public function apres(): array
    {
        return ['scores:calculer-reprise', 'dirigeants:rattacher'];
    }

    protected function phases(): array
    {
        return [self::STOCK, self::FERMEES, self::SORTIS, self::SCORES_SANS_VENDEUR];
    }

    protected function executer(): void
    {
        $au = JourDuCalcul::aujourdhui();
        $candidats = PopulationALaDate::candidats($au);
        $this->ecrites = 0;
        $this->retirees = 0;
        $this->scoresRetires = 0;

        foreach (array_slice($this->phases(), $this->phaseDeDepart($this->phases())) as $phase) {
            $this->phase = $phase;

            match ($phase) {
                self::STOCK, self::FERMEES => $this->parcourirParCle($candidats[$phase], self::TAILLE_LOT, function (Collection $lignes) use ($au): void {
                    /** @var Collection<int, Model> $lignes */
                    ['ecrites' => $ecrites, 'retirees' => $retirees] = Vendeurs::calculer($lignes->pluck('siren')->all(), $au);
                    $this->ecrites += $ecrites;
                    $this->retirees += $retirees;
                    $this->traite($lignes->count());
                }),
                self::SORTIS => $this->parcourirParCle(VendeurPotentiel::query()->select(['id', 'siren']), self::TAILLE_LOT, function (Collection $lignes) use ($au): void {
                    /** @var Collection<int, VendeurPotentiel> $lignes */
                    $this->retirees += Vendeurs::retirerLesSortis($lignes, $au);
                    $this->traite($lignes->count());
                }),
                self::SCORES_SANS_VENDEUR => $this->parcourirParCle(VendeurScore::query()->select(['id', 'siren']), self::TAILLE_LOT, function (Collection $lignes): void {
                    /** @var Collection<int, VendeurScore> $lignes */
                    $this->scoresRetires += Vendeurs::retirerLesScoresSansVendeur($lignes);
                    $this->traite($lignes->count());
                }),
            };
        }

        $this->line("lignes écrites : {$this->ecrites}, retirées : {$this->retirees} (vendeur_potentiels) ; scores sans vendeur retirés : {$this->scoresRetires}");
    }
}
