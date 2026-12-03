<?php

namespace App\Domaines\Scores\Taches;

use App\Domaines\Commun\Taches\PositionEnPhases;
use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Scores\Ecriture\PopulationALaDate;
use App\Domaines\Scores\Ecriture\Valorisations;
use App\Domaines\Scores\Regles\JourDuCalcul;
use App\Models\Company;
use App\Models\CompanyValuation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Écrit `company_valuations` : une fourchette de prix, sa base, sa confiance et sa date pour chaque cible
 * (`companies.is_target`) et chaque vendeur de la population (ADR-016). Une ligne dont l'empreinte n'a pas changé n'est
 * pas réécrite ; la valorisation d'une entreprise qui n'est plus cible ni vendeur est retirée.
 *
 * Quatre phases, chacune parcourue par clé, position `<phase>:<clé>` : les cibles, les vendeurs du stock SIRENE, les
 * vendeurs fermés plus tard, puis les valorisations sorties.
 */
final class Valoriser extends Tache
{
    use PositionEnPhases;

    private const TAILLE_LOT = 1000;

    private const CIBLES = 'cibles';

    private const STOCK = 'stock';

    private const FERMEES = 'fermees';

    private const SORTIES = 'sorties';

    private int $ecrites = 0;

    private int $retirees = 0;

    protected $signature = 'scores:valoriser';

    protected $description = 'Valorise chaque cible et chaque vendeur en fourchette, avec sa base, et retire la valorisation de ceux qui n\'en sont plus';

    public function chaine(): ?string
    {
        return 'nuit';
    }

    /**
     * Après les ventes et la marque « fragile », qui décident de la population et de la santé, les comptes et les
     * tranches d'effectif, ses bases.
     *
     * @return list<string>
     */
    public function apres(): array
    {
        return ['scores:ecrire-ventes', 'scores:marquer-difficultes', 'comptes:rattacher', 'effectifs:ecrire-tranches'];
    }

    protected function phases(): array
    {
        return [self::CIBLES, self::STOCK, self::FERMEES, self::SORTIES];
    }

    protected function executer(): void
    {
        $au = JourDuCalcul::aujourdhui();
        $candidats = PopulationALaDate::candidats($au);
        $this->ecrites = 0;
        $this->retirees = 0;

        foreach (array_slice($this->phases(), $this->phaseDeDepart($this->phases())) as $phase) {
            $this->phase = $phase;

            match ($phase) {
                self::CIBLES => $this->parcourirParCle(Company::query()->select(['id', 'siren'])->where('is_target', true), self::TAILLE_LOT, function (Collection $lignes) use ($au): void {
                    /** @var Collection<int, Company> $lignes */
                    $this->ecrites += Valorisations::calculer($lignes->pluck('siren')->all(), $au);
                    $this->traite($lignes->count());
                }),
                self::STOCK, self::FERMEES => $this->parcourirParCle($candidats[$phase], self::TAILLE_LOT, function (Collection $lignes) use ($au): void {
                    /** @var Collection<int, Model> $lignes */
                    $this->ecrites += Valorisations::calculerVendeurs($lignes->pluck('siren')->all(), $au);
                    $this->traite($lignes->count());
                }),
                self::SORTIES => $this->parcourirParCle(CompanyValuation::query()->select(['id', 'siren']), self::TAILLE_LOT, function (Collection $lignes) use ($au): void {
                    /** @var Collection<int, CompanyValuation> $lignes */
                    $this->retirees += Valorisations::retirerLesSorties($lignes, $au);
                    $this->traite($lignes->count());
                }),
            };
        }

        $this->line("valorisations écrites : {$this->ecrites}, retirées : {$this->retirees}");
    }
}
