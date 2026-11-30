<?php

namespace App\Domaines\Commun\Comparaison;

use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;

/**
 * Tirage de l'échantillon d'une comparaison (ADR-011, « Banc de comparaison ») : des entreprises au
 * hasard parmi celles que le domaine désigne, au SIREN bien formé, jusqu'à la taille voulue. Le
 * SIREN se valide ici, sa clé de Luhn ne s'exprimant pas en SQL portable. Un tirage par manque à
 * combler, sans les lignes déjà tirées : un SIREN mal formé est rare, le second tirage aussi.
 */
final class Echantillon
{
    /**
     * @param  Builder<Company>  $entreprises  celles que le domaine compare, retirées exclues par défaut
     * @return list<int> les id tirés, au plus `$taille`
     */
    public static function tirer(Builder $entreprises, int $taille): array
    {
        $tirees = [];
        $retenues = [];

        if ($taille <= 0) {
            return [];
        }

        do {
            $lot = (clone $entreprises)
                ->select(['id', 'siren'])
                ->where('siren', '<>', '')
                ->whereKeyNot($tirees)
                ->inRandomOrder()
                ->limit($taille - count($retenues))
                ->get();

            foreach ($lot as $entreprise) {
                $tirees[] = $entreprise->id;

                try {
                    Rattachement::valider((string) $entreprise->siren);
                    $retenues[] = $entreprise->id;
                } catch (SirenInvalide) {
                    continue;
                }
            }
        } while ($lot->isNotEmpty() && count($retenues) < $taille);

        return $retenues;
    }
}
