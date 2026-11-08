<?php

namespace App\Domaines\Commun\Provenance;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Tient une table d'historique : une ligne par valeur, ouverte tant que `fin_le` est vide
 * (ADR-011, règle 3 de l'ADR-010).
 *
 * Une valeur inchangée se reconnaît par les casts du modèle : il en déclare un pour chaque
 * colonne de valeurs non textuelle, sinon une valeur relue autrement compterait comme changée.
 */
final class Historique
{
    /**
     * @template TModele of Model
     *
     * @param  class-string<TModele>  $modele
     * @param  array<string, mixed>  $cle
     * @param  array<string, mixed>  $valeurs
     * @return TModele
     *
     * @throws LogicException
     */
    public static function changer(string $modele, array $cle, array $valeurs, string $source, CarbonInterface $le): Model
    {
        return DB::transaction(function () use ($modele, $cle, $valeurs, $source, $le): Model {
            $ouverte = self::ligneOuverte($modele, $cle);

            if ($ouverte !== null) {
                if (self::porteDejaLesValeurs($ouverte, $valeurs)) {
                    return $ouverte;
                }

                self::fermerLigne($ouverte, $le);
            }

            return $modele::query()->forceCreate($cle + $valeurs + [
                'source' => $source,
                'debut_le' => $le,
                'fin_le' => null,
            ]);
        });
    }

    /**
     * @param  class-string<Model>  $modele
     * @param  array<string, mixed>  $cle
     * @return bool faux s'il n'y a pas de ligne ouverte
     *
     * @throws LogicException
     */
    public static function fermer(string $modele, array $cle, CarbonInterface $le): bool
    {
        return DB::transaction(function () use ($modele, $cle, $le): bool {
            $ouverte = self::ligneOuverte($modele, $cle);

            if ($ouverte === null) {
                return false;
            }

            self::fermerLigne($ouverte, $le);

            return true;
        });
    }

    /**
     * @template TModele of Model
     *
     * @param  class-string<TModele>  $modele
     * @param  array<string, mixed>  $cle
     * @return TModele|null
     */
    private static function ligneOuverte(string $modele, array $cle): ?Model
    {
        // Sous MySQL, le verrou range à la suite deux écritures sur une même ligne ouverte. Il ne
        // protège ni une clé sans ligne ouverte, ni PostgreSQL en READ COMMITTED : seul un index
        // unique partiel (`WHERE fin_le IS NULL`) sur la table réelle empêcherait deux lignes ouvertes.
        $ouvertes = $modele::query()->where($cle)->whereNull('fin_le')->lockForUpdate()->get();

        if ($ouvertes->count() > 1) {
            throw new LogicException("Plusieurs lignes ouvertes dans {$modele} pour une même clé.");
        }

        return $ouvertes->first();
    }

    /**
     * @param  array<string, mixed>  $valeurs
     */
    private static function porteDejaLesValeurs(Model $ouverte, array $valeurs): bool
    {
        // Sur une copie : la ligne ouverte garde ses valeurs si elle doit être fermée.
        return ! (clone $ouverte)->forceFill($valeurs)->isDirty(array_keys($valeurs));
    }

    private static function fermerLigne(Model $ouverte, CarbonInterface $le): void
    {
        if ($le->lessThan(Date::parse($ouverte->getAttribute('debut_le')))) {
            throw new LogicException('Une valeur ne peut pas être datée d\'avant la ligne ouverte.');
        }

        $ouverte->forceFill(['fin_le' => $le])->save();
    }
}
