<?php

namespace App\Domaines\Scores\Taches;

use App\Domaines\Commun\Taches\PositionEnPhases;
use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Scores\Ecriture\ScoresReprise;
use App\Domaines\Scores\Regles\JourDuCalcul;
use App\Models\Company;
use App\Models\OpportunityScore;
use Illuminate\Database\Eloquent\Collection;

/**
 * Écrit `opportunity_scores` : le score reprise de chaque cible (`companies.is_target`), noté par `ScoreReprise` (ADR-016).
 * Une ligne dont l'empreinte n'a pas changé n'est pas réécrite ; l'empreinte contient les mois écoulés depuis le dernier
 * événement de la procédure, donc la note vieillit avec elle. Le score d'une entreprise qui n'est plus cible est retiré.
 *
 * Deux phases, chacune parcourue par clé, position `<phase>:<clé>` : les cibles, puis les scores sortis.
 */
final class CalculerScoresReprise extends Tache
{
    use PositionEnPhases;

    private const TAILLE_LOT = 1000;

    private const CIBLES = 'cibles';

    private const SORTIES = 'sorties';

    private int $ecrites = 0;

    private int $retirees = 0;

    protected $signature = 'scores:calculer-reprise';

    protected $description = 'Calcule le score reprise de chaque cible et retire celui des entreprises qui ne le sont plus';

    public function chaine(): ?string
    {
        return 'nuit';
    }

    /**
     * Après la valorisation, dans l'ordre de la chaîne des scores (ADR-016).
     *
     * @return list<string>
     */
    public function apres(): array
    {
        return ['scores:valoriser'];
    }

    protected function phases(): array
    {
        return [self::CIBLES, self::SORTIES];
    }

    protected function executer(): void
    {
        $au = JourDuCalcul::aujourdhui();
        $this->ecrites = 0;
        $this->retirees = 0;

        foreach (array_slice($this->phases(), $this->phaseDeDepart($this->phases())) as $phase) {
            $this->phase = $phase;

            match ($phase) {
                self::CIBLES => $this->parcourirParCle(Company::query()->select('id')->where('is_target', true), self::TAILLE_LOT, function (Collection $lignes) use ($au): void {
                    /** @var Collection<int, Company> $lignes */
                    $this->ecrites += ScoresReprise::calculer($lignes->modelKeys(), $au);
                    $this->traite($lignes->count());
                }),
                self::SORTIES => $this->parcourirParCle(OpportunityScore::query()->select(['id', 'company_id']), self::TAILLE_LOT, function (Collection $lignes): void {
                    /** @var Collection<int, OpportunityScore> $lignes */
                    $this->retirees += ScoresReprise::retirerLesSorties($lignes);
                    $this->traite($lignes->count());
                }),
            };
        }

        $this->line("scores écrits : {$this->ecrites}, retirés : {$this->retirees}");
    }
}
