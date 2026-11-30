<?php

namespace App\Domaines\Effectifs\Taches;

use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Effectifs\Ecriture\TranchesEffectif;
use App\Models\SireneEntreprise;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;

/**
 * Écrit la tranche d'effectif de SIRENE, chargée chaque mois dans `sirene_entreprises`, chez
 * chaque entreprise du stock et dans l'historique des tranches du périmètre suivi (ADR-015). La
 * date du fichier (`MAX(imported_at)`) est la seule position : un fichier déjà écrit n'est pas
 * relu, et un passage interrompu se refait en entier, ses écritures n'écrivant rien de plus sur
 * une valeur inchangée.
 */
final class EcrireTranches extends Tache
{
    private const TAILLE_LOT = 1000;

    protected $signature = 'effectifs:ecrire-tranches';

    protected $description = 'Écrit la tranche d\'effectif du fichier SIRENE chez chaque entreprise du stock, et son historique';

    public function chaine(): ?string
    {
        return 'nuit';
    }

    /**
     * Après la qualification et le chargement du stock SIRENE, dont il lit les tranches (#534).
     *
     * @return list<string>
     */
    public function apres(): array
    {
        return ['procedures:qualifier-entreprises', 'identite:charger-stock-sirene'];
    }

    protected function executer(): void
    {
        $fichier = SireneEntreprise::query()->max('imported_at');

        if (! is_string($fichier)) {
            $this->info('Aucun fichier SIRENE chargé.');

            return;
        }

        if ($this->position() === $fichier) {
            $this->info("Fichier du {$fichier} déjà écrit.");

            return;
        }

        $le = Date::parse($fichier);

        SireneEntreprise::query()
            ->select(['id', 'siren', 'tranche_effectif', 'annee_effectif'])
            ->chunkById(self::TAILLE_LOT, function (Collection $unites) use ($le): void {
                $this->traite(TranchesEffectif::ecrire($unites, $le));
            });

        $this->avancer($fichier);
    }
}
