<?php

namespace App\Domaines\Procedures\Taches;

use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Procedures\Ecriture\AnnoncesProcedures;
use App\Models\BodaccAnnouncement;
use Illuminate\Database\Eloquent\Collection;

/**
 * Rend ses annonces en attente à une entreprise apparue depuis leur lecture (ADR-012).
 */
final class RattacherAnnonces extends Tache
{
    private const TAILLE_LOT = 500;

    protected $signature = 'procedures:rattacher-annonces';

    protected $description = 'Rend à leur entreprise les annonces de procédure qui l\'attendaient';

    private int $sirenMalForme = 0;

    public function chaine(): ?string
    {
        return 'nuit';
    }

    /**
     * @return list<string>
     */
    public function apres(): array
    {
        return ['procedures:lire-annonces-bodacc'];
    }

    protected function executer(): void
    {
        $this->sirenMalForme = 0;

        $this->parcourirParCle(
            BodaccAnnouncement::query()->whereNull('company_id')->whereNotNull('siren'),
            self::TAILLE_LOT,
            function (Collection $annonces): void {
                $entreprises = Rattachement::correspondances($this->sirensValides($annonces));

                foreach ($entreprises as $siren => $entrepriseId) {
                    $this->traite(AnnoncesProcedures::rattacher((string) $siren, $entrepriseId));
                    Rattachement::retirer((string) $siren);
                }
            },
        );

        $this->line("annonces au SIREN mal formé : {$this->sirenMalForme}");
    }

    /**
     * Un SIREN mal formé n'a pas d'entreprise : il est compté à part, sans faire échouer la tâche,
     * dont la qualification de nuit dépend (comme à la lecture, ADR-012).
     *
     * @param  Collection<int, BodaccAnnouncement>  $annonces
     * @return list<string>
     */
    private function sirensValides(Collection $annonces): array
    {
        $valides = [];

        foreach ($annonces as $annonce) {
            try {
                $valides[Rattachement::valider((string) $annonce->siren)] = true;
            } catch (SirenInvalide) {
                $this->sirenMalForme++;
            }
        }

        return array_map(strval(...), array_keys($valides));
    }
}
