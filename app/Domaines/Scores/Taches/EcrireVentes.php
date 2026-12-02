<?php

namespace App\Domaines\Scores\Taches;

use App\Domaines\Commun\Taches\PositionEnPhases;
use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Scores\Ecriture\Ventes;
use App\Support\CacheKeys;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Écrit dans `ventes` une ligne par preuve publiée qu'une entreprise a vendu : presse, jugement qui
 * arrête un plan de cession, vente de fonds suivie de la radiation du cédant (ADR-016). Trois phases,
 * chacune parcourue par clé ; la position est `<preuve>:<clé>`. Un passage fini repart du début au
 * suivant, pour compter une radiation parue après sa vente de fonds ou retirer une vente qui ne se prouve
 * plus ; une écriture rejouée sur des sources inchangées n'écrit rien et laisse la génération des scores.
 * Hors de la chaîne de nuit jusqu'à la bascule du lot (#576).
 */
final class EcrireVentes extends Tache
{
    use PositionEnPhases;

    private const TAILLE_LOT = 1000;

    protected $signature = 'scores:ecrire-ventes';

    protected $description = 'Écrit les preuves de vente des entreprises : presse, jugements de plan de cession, ventes de fonds';

    protected function phases(): array
    {
        return Ventes::PREUVES;
    }

    protected function executer(): void
    {
        $ecrites = 0;

        foreach (array_slice($this->phases(), $this->phaseDeDepart($this->phases())) as $preuve) {
            $this->phase = $preuve;

            $this->parcourirParCle(Ventes::requete($preuve), self::TAILLE_LOT, function (Collection $lignes) use ($preuve, &$ecrites): void {
                /** @var Collection<int, Model> $lignes */
                $nombre = Ventes::ecrire($preuve, $lignes);
                $ecrites += $nombre;
                $this->traite($nombre);
            });
        }

        if ($ecrites > 0) {
            CacheKeys::changerGenerationScores();
        }
    }
}
