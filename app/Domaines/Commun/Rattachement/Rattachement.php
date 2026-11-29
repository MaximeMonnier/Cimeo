<?php

namespace App\Domaines\Commun\Rattachement;

use App\Models\Company;
use App\Models\RattachementEnAttente;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;

/**
 * Rattache une donnée qui porte un SIREN à l'entreprise de ce SIREN (ADR-011, règle 1 de
 * l'ADR-010). N'en crée ni n'en restaure aucune : un SIREN sans entreprise attend que le domaine
 * identité la crée.
 */
final class Rattachement
{
    /**
     * @return Company|null l'entreprise, retirée comprise ; null si le SIREN est mis en attente
     *
     * @throws SirenInvalide
     */
    public static function entreprise(string $siren, string $domaine): ?Company
    {
        $sirenValide = self::valider($siren);
        $entreprise = Company::withTrashed()->where('siren', $sirenValide)->first();

        if ($entreprise === null) {
            self::mettreEnAttente($sirenValide, $domaine);
        }

        return $entreprise;
    }

    /**
     * L'entreprise de chaque SIREN d'un lot, retirée comprise, en une requête. N'écrit rien, pas
     * même une mise en attente : chaque domaine écrit son `company_id` (ADR-010, règle 1).
     *
     * @param  list<string>  $sirens  un SIREN mal formé lève `SirenInvalide` pour tout le lot : l'appelant
     *                                passe d'abord chacun par `valider()` et compte les mal formés à part
     * @return array<string, int> id de l'entreprise, par SIREN valide ; un SIREN sans entreprise n'y figure pas
     *
     * @throws SirenInvalide
     */
    public static function correspondances(array $sirens): array
    {
        if ($sirens === []) {
            return [];
        }

        $valides = array_map(self::valider(...), $sirens);

        return Company::withTrashed()->whereIn('siren', $valides)->pluck('id', 'siren')->all();
    }

    /**
     * @return Builder<RattachementEnAttente> du plus ancien au plus récent
     */
    public static function enAttente(?string $domaine = null): Builder
    {
        return RattachementEnAttente::query()
            ->when($domaine !== null, fn (Builder $requete): Builder => $requete->where('domaine', $domaine))
            ->orderBy('premiere_vue_le')
            ->orderBy('id');
    }

    /**
     * @param  string  $siren  tel que lu dans la file : neuf chiffres, sans espaces
     * @return int le nombre de lignes supprimées
     */
    public static function retirer(string $siren): int
    {
        return RattachementEnAttente::query()->where('siren', $siren)->delete();
    }

    /**
     * @return string le SIREN sans espaces
     *
     * @throws SirenInvalide
     */
    public static function valider(string $siren): string
    {
        $sansEspaces = (string) preg_replace('/\s+/', '', $siren);

        if (preg_match('/^\d{9}$/', $sansEspaces) !== 1
            || $sansEspaces === '000000000'
            || ! self::cleDeLuhnJuste($sansEspaces)) {
            throw new SirenInvalide($siren);
        }

        return $sansEspaces;
    }

    private static function cleDeLuhnJuste(string $chiffres): bool
    {
        $somme = 0;

        foreach (array_reverse(str_split($chiffres)) as $rang => $chiffre) {
            $valeur = $rang % 2 === 1 ? (int) $chiffre * 2 : (int) $chiffre;
            $somme += $valeur > 9 ? $valeur - 9 : $valeur;
        }

        return $somme % 10 === 0;
    }

    private static function mettreEnAttente(string $siren, string $domaine): void
    {
        $maintenant = Date::now();

        // L'index unique (siren, domaine) décide de la mise à jour, qui garde `premiere_vue_le`.
        RattachementEnAttente::query()->upsert([[
            'siren' => $siren,
            'domaine' => $domaine,
            'premiere_vue_le' => $maintenant,
            'derniere_vue_le' => $maintenant,
            'created_at' => $maintenant,
            'updated_at' => $maintenant,
        ]], ['siren', 'domaine'], ['derniere_vue_le', 'updated_at']);
    }
}
