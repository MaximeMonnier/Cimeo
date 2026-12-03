<?php

namespace App\Domaines\Scores\Regles;

use App\Support\TrancheEffectif;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Qui est un vendeur (`METIER.md`, § Vendeur ; ADR-016) : une entreprise en activité, d'au moins un
 * salarié ou d'un chiffre d'affaires positif au dernier exercice, hors procédure, hors société de
 * détention de toute taille, hors vente de moins de deux ans. Aucun signal n'est exigé pour entrer.
 * Règle pure, lue à la date `$au`.
 */
final class PopulationVendeur
{
    /** Incrémentée à chaque changement de la règle : la nuit suivante recalcule les lignes qu'elle note. */
    public const VERSION = 1;

    public const HORS_ACTIVITE = 'hors_activite';

    public const TROP_PETITE = 'trop_petite';

    public const EN_PROCEDURE = 'en_procedure';

    public const DETENTION = 'detention';

    public const A_VENDU = 'a_vendu';

    /** Une entreprise qui a vendu sort des vendeurs pendant ce délai, puis y revient. */
    public const DELAI_APRES_VENTE_EN_MOIS = 24;

    /**
     * La règle appliquée à une entreprise lue à la date `$au`.
     *
     * @param  bool  $detentionExclue  faux : la société de détention n'est pas écartée, `vendeur_potentiels` la garde marquée, sans score
     */
    public static function exclusionDe(EntrepriseALaDate $entreprise, CarbonImmutable $au, bool $detentionExclue = true): ?string
    {
        return self::exclusion(
            $entreprise->enActivite,
            $entreprise->tranche,
            $entreprise->chiffreAffaires,
            $entreprise->enProcedure(),
            $detentionExclue && $entreprise->societeDeDetention,
            $entreprise->ventes,
            $au,
        );
    }

    /**
     * @param  iterable<CarbonInterface>  $ventes  dates des ventes ; une vente après `$au` n'est pas connue ce jour-là
     * @param  int|null  $chiffreAffaires  celui du dernier exercice clos, non du plus grand
     * @return string|null le motif de la première exclusion, null : l'entreprise est un vendeur
     */
    public static function exclusion(
        bool $enActivite,
        ?string $trancheEffectif,
        ?int $chiffreAffaires,
        bool $enProcedure,
        bool $societeDeDetention,
        iterable $ventes,
        CarbonImmutable $au,
    ): ?string {
        if (! $enActivite) {
            return self::HORS_ACTIVITE;
        }

        if ($enProcedure) {
            return self::EN_PROCEDURE;
        }

        if ($societeDeDetention) {
            return self::DETENTION;
        }

        if (! TrancheEffectif::hasDeclaredStaff($trancheEffectif) && ($chiffreAffaires ?? 0) <= 0) {
            return self::TROP_PETITE;
        }

        return self::aVenduDepuisMoinsDeDeuxAns($ventes, $au) ? self::A_VENDU : null;
    }

    /**
     * @param  iterable<CarbonInterface>  $ventes
     */
    public static function aVenduDepuisMoinsDeDeuxAns(iterable $ventes, CarbonImmutable $au): bool
    {
        $limite = $au->subMonths(self::DELAI_APRES_VENTE_EN_MOIS)->toDateString();

        foreach ($ventes as $vente) {
            if ($vente->toDateString() <= $au->toDateString() && $vente->toDateString() > $limite) {
                return true;
            }
        }

        return false;
    }
}
