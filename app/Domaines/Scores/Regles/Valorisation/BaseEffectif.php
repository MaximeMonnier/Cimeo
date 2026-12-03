<?php

namespace App\Domaines\Scores\Regles\Valorisation;

use App\Services\NafService;
use App\Support\TrancheEffectif;

/**
 * La valorisation sur l'effectif, sans comptes : l'effectif approché de la tranche × le prix par employé du secteur,
 * ajusté de la santé et des difficultés. La fourchette suit les bornes de la tranche (`TrancheEffectif::bornes()`). Une
 * tranche inconnue, `NN` ou `00` n'est pas un effectif connu (ADR-015) : sans comptes, l'entreprise est non estimable.
 * Règle pure.
 */
final class BaseEffectif
{
    public static function estimer(EntrepriseValorisee $entreprise, NafService $naf): ?Estimation
    {
        $code = trim((string) $entreprise->tranche);
        $bornes = TrancheEffectif::bornes($code);

        if ($bornes === null) {
            return null;
        }

        [$bas, $haut] = $bornes;
        // La valeur approchée de l'ancien code n'est pas toujours dans sa tranche (200 à 249 : 300) : elle est ramenée dedans.
        $approche = min(max(TrancheEffectif::approxHeadcount($code), $bas), $haut);
        $prix = $naf->prixParEmploye($entreprise->codeNaf);
        $sante = Coefficients::santeEffectif($entreprise->sante);
        $difficultes = Coefficients::difficultes($entreprise->raisons);
        $valeur = fn (int $salaries): int => Coefficients::plafonner((int) round($salaries * $prix * $sante * $difficultes));

        return new Estimation(
            Valorisation::EFFECTIF,
            $valeur($bas),
            $valeur($approche),
            $valeur($haut),
            'low',
            ['multiples_effectifs'],
            'Effectif de la tranche « '.TrancheEffectif::label($code)." » (environ {$approche}) × prix par employé du secteur ".Valorisation::euros($prix).", ajusté de la santé et des difficultés ; fourchette aux bornes de la tranche ({$bas} à {$haut} salariés).",
            [
                'tranche' => $code,
                'effectif_approche' => $approche,
                'borne_basse' => $bas,
                'borne_haute' => $haut,
                'secteur' => $entreprise->codeNaf,
                'prix_par_employe' => $prix,
                'coefficient_sante' => $sante,
                'ajustement_difficultes' => $difficultes,
            ],
        );
    }
}
