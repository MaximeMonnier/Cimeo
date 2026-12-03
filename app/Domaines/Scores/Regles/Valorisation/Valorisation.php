<?php

namespace App\Domaines\Scores\Regles\Valorisation;

use App\Services\NafService;
use Carbon\CarbonImmutable;

/**
 * La valorisation d'une cible ou d'un vendeur, en fourchette, sur la meilleure base disponible (ADR-016) : les comptes
 * d'un exercice clos depuis moins de 24 mois, à défaut des comptes plus anciens, à défaut l'effectif de la tranche × le
 * prix par employé du secteur. Une seule base, jamais une moyenne ; « non estimable » seulement sans aucune base.
 * Aucun bonus des marchés publics (R67) : le lot 9 le rend s'il le décide. Règle pure.
 */
final class Valorisation
{
    /** Incrémentée à chaque changement de règle ou de coefficient : elle entre dans l'empreinte de la ligne écrite. */
    public const VERSION = 1;

    public const COMPTES_RECENTS = 'comptes_recents';

    public const COMPTES_ANCIENS = 'comptes_anciens';

    public const EFFECTIF = 'effectif';

    public const AUCUNE = 'aucune';

    public static function estimer(EntrepriseValorisee $entreprise, CarbonImmutable $au, NafService $naf): Estimation
    {
        return BaseComptes::estimer($entreprise, $au, $naf)
            ?? BaseEffectif::estimer($entreprise, $naf)
            ?? Estimation::nonEstimable();
    }

    /** Un montant lu par une personne : « 1 200 000 € ». */
    public static function euros(int $montant): string
    {
        return number_format($montant, 0, ',', ' ').' €';
    }
}
