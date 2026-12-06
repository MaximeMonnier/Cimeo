<?php

namespace App\Domaines\Comptes\Regles;

use Carbon\CarbonImmutable;

/**
 * Lecture d'une date publiée par une source des comptes (jeu des ratios, BODACC, RNE), écrite une
 * fois : une valeur illisible ou impossible rend null, jamais une exception (Carbon lève en mode
 * strict sur un format raté).
 */
final class DateLue
{
    /**
     * @param  bool  $aussiJourMoisAnnee  accepter aussi `31/12/2023` (fichiers XML de la DILA) et `31-12-2023` (DECP)
     * @return CarbonImmutable|null le jour de `2023-12-31`, suivi ou non d'une heure (`T…` ou ` …`)
     */
    public static function jour(mixed $valeur, bool $aussiJourMoisAnnee = false): ?CarbonImmutable
    {
        if (! is_string($valeur)) {
            return null;
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[T ].*)?$/', $valeur, $parties) === 1) {
            [, $annee, $mois, $jour] = array_map(intval(...), $parties);
        } elseif ($aussiJourMoisAnnee && preg_match('/^(\d{2})[\/-](\d{2})[\/-](\d{4})$/', $valeur, $parties) === 1) {
            [, $jour, $mois, $annee] = array_map(intval(...), $parties);
        } else {
            return null;
        }

        return checkdate($mois, $jour, $annee) ? CarbonImmutable::create($annee, $mois, $jour) : null;
    }
}
