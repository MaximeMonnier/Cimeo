<?php

namespace App\Domaines\Commun\Provenance;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LogicException;

/**
 * Écrit une valeur avec sa source et sa date (ADR-011, règle 1 de l'ADR-010).
 *
 * La ligne reçue doit être lue entière : une colonne de complément absente de ses attributs
 * compte comme inexistante.
 */
final class Provenance
{
    /**
     * @param  array<string, mixed>  $valeurs  valeurs du groupe, par colonne
     *
     * @throws InvalidArgumentException
     */
    public static function ecrire(Model $ligne, string $groupe, array $valeurs, string $source, CarbonInterface $le): void
    {
        self::exigerUneSource($source);

        $attributs = $ligne->getAttributes();

        foreach ($valeurs as $colonne => $valeur) {
            if (self::estVide($valeur) && ! self::estVide($attributs["{$colonne}_source"] ?? null)) {
                continue;
            }

            $ligne->setAttribute($colonne, $valeur);

            if (array_key_exists("{$colonne}_source", $attributs) && array_key_exists("{$colonne}_maj_le", $attributs)) {
                $ligne->setAttribute("{$colonne}_source", null);
                $ligne->setAttribute("{$colonne}_maj_le", null);
            }
        }

        $ligne->setAttribute("{$groupe}_source", $source);
        $ligne->setAttribute("{$groupe}_maj_le", $le);
        $ligne->save();
    }

    /**
     * @return bool vrai si la valeur a été posée
     *
     * @throws InvalidArgumentException
     * @throws LogicException
     */
    public static function completer(Model $ligne, string $colonne, mixed $valeur, string $source, CarbonInterface $le): bool
    {
        self::exigerUneSource($source);

        $attributs = $ligne->getAttributes();

        if (! array_key_exists("{$colonne}_source", $attributs)) {
            throw new LogicException("La colonne {$colonne} n'a pas de complément.");
        }

        if (! self::estVide($attributs[$colonne] ?? null) || self::estVide($valeur)) {
            return false;
        }

        $ligne->setAttribute($colonne, $valeur);
        $ligne->setAttribute("{$colonne}_source", $source);
        $ligne->setAttribute("{$colonne}_maj_le", $le);
        $ligne->save();

        return true;
    }

    private static function exigerUneSource(string $source): void
    {
        if ($source === '') {
            throw new InvalidArgumentException('Une valeur écrite doit nommer sa source.');
        }
    }

    private static function estVide(mixed $valeur): bool
    {
        return $valeur === null || $valeur === '';
    }
}
