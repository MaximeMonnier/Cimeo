<?php

namespace App\Domaines\Comptes\Taches;

use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Comptes\Ecriture\RattachementComptes;
use App\Models\Company;
use App\Models\DepotComptes;
use App\Models\FinancialData;
use Illuminate\Database\Eloquent\Collection;

/**
 * Rend à leur entreprise les comptes et les dépôts écrits par SIREN avant qu'elle existe (ADR-015),
 * par lots de 500. Les comptes reprennent à leur dernière clé ; les dépôts, bien plus nombreux, se
 * relisent en entier à chaque passage, une ligne rattachée sortant de la requête.
 */
final class RattacherComptes extends Tache
{
    private const TAILLE_LOT = 500;

    protected $signature = 'comptes:rattacher';

    protected $description = 'Rend à leur entreprise les comptes et les dépôts écrits avant qu\'elle existe';

    private int $sirenMalForme = 0;

    /** @var array<int, true> les exercices laissés sans entreprise, par id */
    private array $enCollision = [];

    public function chaine(): ?string
    {
        return 'nuit';
    }

    /**
     * Après la qualification et la création des entreprises en attente, qu'il rattache (#534).
     *
     * @return list<string>
     */
    public function apres(): array
    {
        return ['procedures:qualifier-entreprises', 'identite:creer-entreprises-en-attente'];
    }

    protected function executer(): void
    {
        $this->sirenMalForme = 0;
        $this->enCollision = [];

        $this->parcourirParCle(
            FinancialData::query()
                ->select(['id', 'siren'])
                ->whereNull('company_id')
                ->whereNotNull('siren')
                ->whereIn('siren', Company::withTrashed()->select('siren')),
            self::TAILLE_LOT,
            function (Collection $comptes): void {
                [$rattaches, $restants] = RattachementComptes::exercices($this->entreprises($comptes->pluck('siren')->all()));

                $this->traite($rattaches);

                // Par id : un exercice laissé sans entreprise est relu par les lots suivants du passage.
                foreach ($restants as $id) {
                    $this->enCollision[$id] = true;
                }
            },
        );

        DepotComptes::query()
            ->select(['id', 'siren'])
            ->whereNull('company_id')
            ->whereIn('siren', Company::withTrashed()->select('siren'))
            ->chunkById(self::TAILLE_LOT, function (Collection $depots): void {
                foreach ($this->entreprises($depots->pluck('siren')->all()) as $siren => $entrepriseId) {
                    $this->traite(RattachementComptes::depots((string) $siren, $entrepriseId));
                }
            });

        $this->line("SIREN mal formés : {$this->sirenMalForme}");
        $this->line('exercices laissés sans entreprise, clôture déjà prise : '.count($this->enCollision));
    }

    /**
     * Un SIREN mal formé n'a pas d'entreprise : il se compte à part, sans faire échouer la tâche.
     *
     * @param  list<string>  $sirens
     * @return array<int|string, int> id de l'entreprise, par SIREN valide (clé relue par `(string)` : `Rattachement::correspondances()`)
     */
    private function entreprises(array $sirens): array
    {
        $valides = [];

        foreach (array_unique($sirens) as $siren) {
            try {
                $valides[] = Rattachement::valider((string) $siren);
            } catch (SirenInvalide) {
                $this->sirenMalForme++;
            }
        }

        return Rattachement::correspondances($valides);
    }
}
