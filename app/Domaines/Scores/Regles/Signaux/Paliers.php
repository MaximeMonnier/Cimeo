<?php

namespace App\Domaines\Scores\Regles\Signaux;

use App\Domaines\Scores\Regles\EntrepriseALaDate;
use App\Support\AgeDirigeant;
use App\Support\TrancheEffectif;

/**
 * Le palier de chaque signal d'une entreprise, tel que la mesure les compte (ADR-016) : un signal qui
 * prend des valeurs se range en tranches, un signal oui ou non en `oui` ou `non`.
 */
final class Paliers
{
    public const INCONNU = 'inconnu';

    /**
     * @return array<string, string> signal → palier
     */
    public static function de(EntrepriseALaDate $entreprise): array
    {
        return [
            'age du dirigeant' => self::age($entreprise->age),
            'changements de dirigeant sur 24 mois' => self::parPaliers($entreprise->changementsDeDirection, [1 => '0', 2 => '1', PHP_INT_MAX => '2 ou plus']),
            'retard de depot des comptes' => $entreprise->retardDeDepotEnMois === null
                ? self::INCONNU
                : self::parPaliers($entreprise->retardDeDepotEnMois, [1 => 'a jour', 12 => '1 a 11 mois', 24 => '12 a 23 mois', PHP_INT_MAX => '24 mois ou plus']),
            // Sans tranche connue à la date, l'effectif est inconnu, pas nul (CLAUDE.md, Pièges).
            'effectif' => $entreprise->tranche === null
                ? self::INCONNU
                : self::parPaliers(TrancheEffectif::approxHeadcount($entreprise->tranche), [1 => 'aucun salarie', 10 => '1 a 9', 50 => '10 a 49', 250 => '50 a 249', PHP_INT_MAX => '250 ou plus']),
            'baisse d\'effectif sur 24 mois' => self::ouiNon($entreprise->baisseDEffectif),
            'chiffre d\'affaires' => $entreprise->chiffreAffaires === null
                ? self::INCONNU
                : self::parPaliers($entreprise->chiffreAffaires, [500_000 => 'moins de 500 k', 2_000_000 => '500 k a 2 M', 10_000_000 => '2 M a 10 M', PHP_INT_MAX => '10 M ou plus']),
            'resultat' => match (true) {
                $entreprise->resultat === null => self::INCONNU,
                $entreprise->resultat < 0 => 'perte',
                default => 'benefice',
            },
            'anciennete' => $entreprise->anciennete === null
                ? self::INCONNU
                : self::parPaliers($entreprise->anciennete, [5 => 'moins de 5 ans', 10 => '5 a 9 ans', 20 => '10 a 19 ans', PHP_INT_MAX => '20 ans ou plus']),
            'secteur' => $entreprise->famille ?? self::INCONNU,
            'dissolution amiable' => self::ouiNon($entreprise->dissolutionAmiable),
            'changement de capital' => self::ouiNon($entreprise->changementDeCapital),
            'changement de siege' => self::ouiNon($entreprise->changementDeSiege),
        ];
    }

    private static function age(?int $age): string
    {
        return match (true) {
            $age === null => self::INCONNU,
            $age < AgeDirigeant::SEUIL_APPROCHE => 'moins de '.AgeDirigeant::SEUIL_APPROCHE.' ans',
            $age < AgeDirigeant::SEUIL_ZONE => AgeDirigeant::SEUIL_APPROCHE.' a '.(AgeDirigeant::SEUIL_ZONE - 1).' ans',
            $age < AgeDirigeant::SEUIL_TARDIF => AgeDirigeant::SEUIL_ZONE.' a '.(AgeDirigeant::SEUIL_TARDIF - 1).' ans',
            default => AgeDirigeant::SEUIL_TARDIF.' ans ou plus',
        };
    }

    /**
     * @param  array<int, string>  $bornes  borne haute exclue → libellé, dans l'ordre croissant
     */
    private static function parPaliers(int $valeur, array $bornes): string
    {
        foreach ($bornes as $borne => $libelle) {
            if ($valeur < $borne) {
                return $libelle;
            }
        }

        return (string) end($bornes);
    }

    private static function ouiNon(?bool $valeur): string
    {
        return match ($valeur) {
            null => self::INCONNU,
            true => 'oui',
            false => 'non',
        };
    }
}
