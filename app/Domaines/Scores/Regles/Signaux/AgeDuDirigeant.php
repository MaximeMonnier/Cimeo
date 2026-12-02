<?php

namespace App\Domaines\Scores\Regles\Signaux;

use App\Domaines\Dirigeants\Regles\DirigeantPrincipal;
use App\Models\CompanyOfficer;
use App\Support\AgeDirigeant;
use Carbon\CarbonImmutable;

/**
 * Âge, à la date `$au`, du dirigeant principal en place ce jour-là (ADR-016).
 */
final class AgeDuDirigeant
{
    /**
     * @param  iterable<CompanyOfficer>  $mandats  tous les mandats du SIREN, terminés compris
     * @return int|null null : aucun dirigeant principal, naissance inconnue ou âge hors des bornes
     */
    public static function a(iterable $mandats, CarbonImmutable $au): ?int
    {
        $enPlace = [];

        foreach ($mandats as $mandat) {
            $copie = clone $mandat;
            $copie->is_active = self::enPlace($mandat, $au);
            $enPlace[] = $copie;
        }

        $naissance = DirigeantPrincipal::parmi($enPlace)?->birth_date;

        if ($naissance === null) {
            return null;
        }

        $age = $au->year - $naissance->year - ($au->format('md') < $naissance->format('md') ? 1 : 0);

        return AgeDirigeant::plausible($age);
    }

    /** Un mandat sans date de fin n'est en place que s'il l'est encore ; sans date de début, il l'était. */
    private static function enPlace(CompanyOfficer $mandat, CarbonImmutable $au): bool
    {
        if ($mandat->appointment_date !== null && $mandat->appointment_date->greaterThan($au)) {
            return false;
        }

        return $mandat->removal_date === null ? $mandat->is_active : $mandat->removal_date->greaterThan($au);
    }
}
