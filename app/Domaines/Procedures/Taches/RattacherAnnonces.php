<?php

namespace App\Domaines\Procedures\Taches;

use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Procedures\Ecriture\AnnoncesProcedures;
use App\Models\BodaccAnnouncement;
use App\Models\Company;
use Illuminate\Database\Eloquent\Collection;

/**
 * Rend ses annonces en attente à une entreprise apparue depuis leur lecture (ADR-012).
 */
final class RattacherAnnonces extends Tache
{
    private const TAILLE_LOT = 500;

    protected $signature = 'procedures:rattacher-annonces';

    protected $description = 'Rend à leur entreprise les annonces de procédure qui l\'attendaient';

    public function chaine(): ?string
    {
        return 'procedures';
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
        $this->parcourirParCle(
            BodaccAnnouncement::query()->whereNull('company_id')->whereNotNull('siren'),
            self::TAILLE_LOT,
            function (Collection $annonces): void {
                $entreprises = Company::withTrashed()
                    ->whereIn('siren', $annonces->pluck('siren')->unique()->all())
                    ->pluck('id', 'siren');

                foreach ($entreprises as $siren => $entrepriseId) {
                    $this->traite(AnnoncesProcedures::rattacher((string) $siren, $entrepriseId));
                    Rattachement::retirer((string) $siren);
                }
            },
        );
    }
}
