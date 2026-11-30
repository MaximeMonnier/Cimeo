<?php

namespace App\Domaines\Dirigeants\Ecriture;

use App\Models\Company;
use App\Models\CompanyOfficer;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reprise, une fois, des mandats de l'ancien code (#534, ADR-015) : le SIREN des mandats qu'il écrit
 * encore sans lui, puis l'effacement de ses mandats inactifs ou fermés d'un SIREN que le nouveau code
 * couvre. Ses autres mandats sont gardés : le RNE les ferme au fil de ses passages (`EcritureDirigeants`).
 */
final class RepriseAnciensDirigeants
{
    /** Sources de l'ancien code. */
    public const SOURCES_ANCIENNES = ['annuaire', 'inpi', 'inpi_formalites', 'pappers'];

    /** Sources du nouveau code : un SIREN qui a un mandat de l'une d'elles est couvert. */
    private const SOURCES_NOUVELLES = [EcritureDirigeants::SOURCE, ComplementDirigeants::SOURCE];

    /**
     * Les mandats écrits sans SIREN, dont l'entreprise en a un.
     *
     * @return Builder<CompanyOfficer>
     */
    public static function sansSiren(): Builder
    {
        return CompanyOfficer::query()
            ->whereNull('siren')
            ->whereIn('company_id', Company::withTrashed()->select('id')->where('siren', '<>', ''));
    }

    /**
     * Une seule requête : le SIREN est lu sur l'entreprise par une sous-requête corrélée, que
     * MySQL et PostgreSQL (ADR-009) acceptent dans un UPDATE.
     *
     * @return int les mandats qui ont reçu leur SIREN
     */
    public static function remplirSiren(): int
    {
        return self::sansSiren()->update([
            'siren' => Company::withTrashed()->select('siren')->whereColumn('companies.id', 'company_officers.company_id'),
        ]);
    }

    /**
     * Les mandats de l'ancien code, inactifs ou fermés, d'un SIREN couvert par le nouveau code.
     *
     * @return Builder<CompanyOfficer>
     */
    public static function effacables(): Builder
    {
        return CompanyOfficer::query()
            ->whereIn('source', self::SOURCES_ANCIENNES)
            ->where(fn (Builder $ferme): Builder => $ferme->where('is_active', false)->orWhereNotNull('removal_date'))
            ->whereIn('siren', CompanyOfficer::query()->select('siren')->whereIn('dirigeants_source', self::SOURCES_NOUVELLES));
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
