<?php

namespace App\Domaines\Dirigeants\Taches;

use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Dirigeants\Ecriture\RattachementDirigeants;
use App\Models\Company;
use App\Models\CompanyOfficer;
use App\Models\RneEntreprise;
use Illuminate\Database\Eloquent\Collection;

/**
 * Rend à leur entreprise les mandats et le capital écrits par SIREN avant qu'elle existe (ADR-015),
 * par lots de 500 ; le capital est aussi recopié sur l'entreprise. Les lignes du capital se relisent
 * toutes à chaque passage, mais la requête ne prend que celles dont le SIREN a une entreprise : la
 * plupart des lignes de `rne_entreprises` (employeurs du stock sans fiche) n'y entrent jamais, et
 * une ligne rattachée en sort. Les mandats reprennent à leur dernière clé.
 */
final class RattacherDirigeants extends Tache
{
    private const TAILLE_LOT = 500;

    protected $signature = 'dirigeants:rattacher';

    protected $description = 'Rend à leur entreprise les dirigeants et le capital écrits avant qu\'elle existe';

    private int $sirenMalForme = 0;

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

        $this->rattacherLeCapital();

        $this->parcourirParCle(
            CompanyOfficer::query()
                ->select(['id', 'siren'])
                ->whereNull('company_id')
                ->whereNotNull('siren')
                ->whereIn('siren', Company::withTrashed()->select('siren')),
            self::TAILLE_LOT,
            function (Collection $mandats): void {
                foreach ($this->entreprises($mandats->pluck('siren')->all()) as $siren => $entrepriseId) {
                    $this->traite(RattachementDirigeants::mandats((string) $siren, $entrepriseId));
                }
            },
        );

        $this->line("SIREN mal formés : {$this->sirenMalForme}");
    }

    private function rattacherLeCapital(): void
    {
        RneEntreprise::query()
            ->select(['id', 'siren'])
            ->whereNull('company_id')
            ->whereIn('siren', Company::withTrashed()->select('siren'))
            ->chunkById(self::TAILLE_LOT, function (Collection $lignes): void {
                $this->traite(RattachementDirigeants::capitaux($this->entreprises($lignes->pluck('siren')->all())));
            });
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
