<?php

namespace App\Domaines\Identite\Taches;

use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Identite\Ecriture\IdentiteRegistre;
use App\Models\BodaccScan;
use App\Models\SireneEntreprise;
use Illuminate\Database\Eloquent\Collection;

/**
 * Donne chaque jour aux lignes nouvelles du registre l'identité déjà présente dans le stock des
 * entreprises actives, sans appel (ADR-013), datée du fichier du stock. Une ligne dont le SIREN
 * est absent du stock attend le fichier suivant, qui écrit toutes les lignes du registre.
 */
final class CompleterRegistre extends Tache
{
    private const LOT = 1000;

    protected $signature = 'identite:completer-registre';

    protected $description = 'Complète les lignes nouvelles du registre depuis le stock des entreprises actives';

    public function chaine(): ?string
    {
        return 'nuit';
    }

    /**
     * Après la requalification des procédures (ADR-013, chaîne) : un échec du BODACC qui n'a lu
     * aucune annonce saute l'identité cette nuit-là ; aucune dépendance entre les tâches de l'identité.
     *
     * @return list<string>
     */
    public function apres(): array
    {
        return ['procedures:qualifier-entreprises'];
    }

    protected function executer(): void
    {
        $nouvelles = BodaccScan::query()
            ->select(['id', 'siren'])
            ->whereNull('enriched_at')
            ->whereIn('siren', SireneEntreprise::query()->select('siren'));

        $this->parcourirParCle($nouvelles, self::LOT, function (Collection $lignes): void {
            $stock = SireneEntreprise::query()->whereIn('siren', $lignes->pluck('siren')->unique()->values()->all())->get();

            foreach ($stock as $entreprise) {
                IdentiteRegistre::ecrireDepuisStock($entreprise);
            }

            $this->traite($lignes->count());
        });
    }
}
