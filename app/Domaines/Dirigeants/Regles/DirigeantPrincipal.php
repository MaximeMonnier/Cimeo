<?php

namespace App\Domaines\Dirigeants\Regles;

use App\Domaines\Dirigeants\Ecriture\EcritureDirigeants;
use App\Models\CompanyOfficer;
use Illuminate\Database\Eloquent\Builder;

/**
 * Le dirigeant principal d'une entreprise (ADR-015) : le premier mandat actif d'une personne
 * physique selon le rang de sa fonction, jamais un liquidateur, un conseil ou un contrôle.
 */
final class DirigeantPrincipal
{
    /** Rang des fonctions de direction qui se classent d'abord ; toute autre direction passe après. */
    private const RANGS = [
        '73' => 1, '60' => 1, '51' => 1, '52' => 1, '205' => 1, '140' => 1,
        '30' => 2, '28' => 2, '29' => 2,
        '53' => 3, '69' => 3,
        '101' => 4,
    ];

    private const RANG_AUTRE_DIRECTION = 5;

    /**
     * Les mandats parmi lesquels se choisit le dirigeant principal d'un SIREN : actifs et lus au RNE,
     * seule source du registre (ADR-015). Une règle écrite ici, lue par le registre et la comparaison.
     *
     * @return Builder<CompanyOfficer>
     */
    public static function mandatsRetenables(): Builder
    {
        return CompanyOfficer::query()->where('dirigeants_source', EcritureDirigeants::SOURCE)->where('is_active', true);
    }

    /**
     * Dans un même rang : la date d'effet la plus ancienne, une date vide en dernier, puis l'id.
     *
     * @param  iterable<CompanyOfficer>  $mandats
     * @return CompanyOfficer|null null : aucun mandat retenu, pas de dirigeant principal
     */
    public static function parmi(iterable $mandats): ?CompanyOfficer
    {
        $retenu = null;
        $ordreRetenu = null;

        foreach ($mandats as $mandat) {
            $rang = self::rang($mandat);

            if ($rang === null) {
                continue;
            }

            $date = $mandat->appointment_date?->toDateString();
            $ordre = [$rang, $date === null ? 1 : 0, $date ?? '', $mandat->id];

            if ($ordreRetenu === null || $ordre < $ordreRetenu) {
                $retenu = $mandat;
                $ordreRetenu = $ordre;
            }
        }

        return $retenu;
    }

    private static function rang(CompanyOfficer $mandat): ?int
    {
        if (! $mandat->is_active || $mandat->type !== Mandat::PERSONNE_PHYSIQUE) {
            return null;
        }

        $code = (string) $mandat->role_code;

        if (isset(self::RANGS[$code])) {
            return self::RANGS[$code];
        }

        return RolesDirigeant::estConnu($code) && RolesDirigeant::type($code) === RolesDirigeant::TYPE_DIRECTION
            ? self::RANG_AUTRE_DIRECTION
            : null;
    }
}
