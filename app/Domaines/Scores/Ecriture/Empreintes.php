<?php

namespace App\Domaines\Scores\Ecriture;

use App\Support\CacheKeys;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Recalcul au changement (ADR-016) : une ligne de score garde l'empreinte de ses entrées
 * (`App\Domaines\Commun\Regles\Empreinte`), et ne se recalcule que si cette empreinte a changé. Les
 * tâches parcourent leurs lots par clé (`Tache::parcourirParCle()`) et passent ici pour décider ce
 * qu'elles recalculent et ce qu'elles retirent.
 */
final class Empreintes
{
    /**
     * Les clés d'un lot dont la ligne manque ou dont l'empreinte stockée n'est plus celle des entrées.
     *
     * @param  Builder<Model>  $lignes  les lignes de la table de scores, jamais retirées par cet appel
     * @param  array<string, string>  $actuelles  clé (SIREN ou `company_id`) → empreinte des entrées d'aujourd'hui
     * @return list<string>
     */
    public static function aRecalculer(Builder $lignes, string $colonneCle, array $actuelles): array
    {
        $stockees = $lignes->clone()->whereIn($colonneCle, array_map('strval', array_keys($actuelles)))->pluck('empreinte', $colonneCle);

        return array_values(array_filter(
            array_map('strval', array_keys($actuelles)),
            fn (string $cle): bool => $stockees->get($cle) !== $actuelles[$cle],
        ));
    }

    /**
     * Retire les lignes d'un lot dont la clé n'est plus dans le périmètre.
     *
     * @param  Collection<int, Model>  $lot  lignes existantes de la table de scores
     * @param  list<string>  $restent  clés du lot qui restent dans le périmètre
     * @return int lignes retirées
     */
    public static function retirer(Collection $lot, string $colonneCle, array $restent): int
    {
        $sorties = $lot->reject(fn (Model $ligne): bool => in_array((string) $ligne->getAttribute($colonneCle), $restent, true));

        if ($sorties->isEmpty()) {
            return 0;
        }

        $retirees = $sorties->first()::query()->whereKey($sorties->modelKeys())->delete();
        CacheKeys::changerGenerationScores();

        return $retirees;
    }
}
