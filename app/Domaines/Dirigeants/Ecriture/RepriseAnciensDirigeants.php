<?php

namespace App\Domaines\Dirigeants\Ecriture;

use App\Models\CompanyOfficer;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reprise des mandats de l'ancien code (#534, #552, ADR-015) : l'effacement de tous ses mandats,
 * actifs compris, d'un SIREN que le nouveau code couvre, où le nouveau code fait foi. Ceux d'un
 * SIREN non couvert sont gardés.
 */
final class RepriseAnciensDirigeants
{
    /** Sources de l'ancien code. */
    public const SOURCES_ANCIENNES = ['annuaire', 'inpi', 'inpi_formalites', 'pappers'];

    /**
     * Les mandats de l'ancien code, actifs ou non, d'un SIREN couvert par le nouveau code.
     *
     * @return Builder<CompanyOfficer>
     */
    public static function effacables(): Builder
    {
        return CompanyOfficer::query()
            ->whereIn('source', self::SOURCES_ANCIENNES)
            ->whereIn('siren', MandatsDuSiren::sirenCouverts());
    }

    /**
     * Les mandats de l'ancien code que la reprise garde.
     *
     * @return Builder<CompanyOfficer>
     */
    public static function gardes(): Builder
    {
        return CompanyOfficer::query()
            ->whereIn('source', self::SOURCES_ANCIENNES)
            ->whereNotIn('id', self::effacables()->select('id'));
    }

    /**
     * Par lots, pour borner chaque verrou.
     *
     * @return int les mandats effacés
     */
    public static function effacer(int $taille): int
    {
        $effaces = 0;

        do {
            $ids = self::effacables()->orderBy('id')->limit($taille)->pluck('id');
            $effaces += CompanyOfficer::query()->whereKey($ids)->delete();
        } while ($ids->count() === $taille);

        return $effaces;
    }
}
