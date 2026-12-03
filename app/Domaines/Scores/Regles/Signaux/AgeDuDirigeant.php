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
     * Le dirigeant principal en place à la date `$au` : un mandat sans date de fin n'est en place que s'il
     * l'est encore, un mandat commencé après `$au` ne l'est pas.
     *
     * @param  iterable<CompanyOfficer>  $mandats  tous les mandats du SIREN, terminés compris
     */
    public static function principal(iterable $mandats, CarbonImmutable $au): ?CompanyOfficer
    {
        $enPlace = [];

        foreach ($mandats as $mandat) {
            $copie = clone $mandat;
            $copie->is_active = self::enPlace($mandat, $au);
            $enPlace[] = $copie;
        }

        return DirigeantPrincipal::parmi($enPlace);
    }

    /**
     * @param  iterable<CompanyOfficer>  $mandats  tous les mandats du SIREN, terminés compris
     * @return int|null null : aucun dirigeant principal, naissance inconnue ou âge hors des bornes
     */
    public static function a(iterable $mandats, CarbonImmutable $au): ?int
    {
        $naissance = self::principal($mandats, $au)?->birth_date;

        if ($naissance === null) {
            return null;
        }

        // Années révolues : la partie entière de l'écart.
        return AgeDirigeant::plausible((int) $naissance->diffInYears($au));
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
