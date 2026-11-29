<?php

namespace App\Domaines\Commun\Regles;

use App\Models\Company;
use App\Models\SireneEntreprise;
use Illuminate\Database\Eloquent\Builder;

/**
 * Les SIREN dont on garde dirigeants, capital, opposition, comptes et historique des tranches
 * (ADR-015) : toute entreprise de `companies`, retirées comprises, et toute unité de
 * `sirene_entreprises` qui a un salarié (cibles et vendeurs de `METIER.md`). Aucune entreprise
 * n'est créée pour un SIREN du périmètre.
 */
final class PerimetreSuivi
{
    /**
     * @return Builder<Company> une colonne `siren`, sans doublon d'une table à l'autre
     */
    public static function requeteSirens(): Builder
    {
        // `union()` est celle du query builder, que le builder Eloquent transmet : elle dédoublonne
        // les SIREN présents dans les deux tables.
        return self::entreprises()->select('siren')->union(self::employeurs()->select('siren'));
    }

    /**
     * Ceux des SIREN reçus qui sont dans le périmètre, dans l'ordre reçu et sans doublon, en deux
     * requêtes au plus quel que soit le nombre de SIREN : pour une lecture en masse.
     *
     * @param  list<string>  $sirens
     * @return list<string>
     */
    public static function parmi(array $sirens): array
    {
        $sirens = array_values(array_unique($sirens));

        if ($sirens === []) {
            return [];
        }

        $suivis = self::entreprises()->whereIn('siren', $sirens)->pluck('siren')->all();
        $restants = array_values(array_diff($sirens, $suivis));

        if ($restants !== []) {
            $suivis = [...$suivis, ...self::employeurs()->whereIn('siren', $restants)->pluck('siren')->all()];
        }

        $suivis = array_flip($suivis);

        return array_values(array_filter($sirens, fn (string $siren): bool => isset($suivis[$siren])));
    }

    /**
     * @return Builder<Company> retirées comprises
     */
    private static function entreprises(): Builder
    {
        return Company::withTrashed();
    }

    /**
     * @return Builder<SireneEntreprise> les unités qui ont un salarié
     */
    private static function employeurs(): Builder
    {
        return SireneEntreprise::query()->where('est_employeur', true);
    }
}
