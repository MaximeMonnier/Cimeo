<?php

namespace App\Domaines\Scores\Regles\Valorisation;

use App\Services\NafService;
use App\Support\TrancheEffectif;

/**
 * La valorisation sur l'effectif, sans comptes : l'effectif approché de la tranche × le prix par employé du secteur,
 * ajusté de la santé et des difficultés. La fourchette suit les bornes de la tranche. Une tranche inconnue, `NN` ou `00`
 * n'est pas un effectif connu (ADR-015) : sans comptes, l'entreprise est non estimable. Règle pure.
 */
final class BaseEffectif
{
    /**
     * Bornes de chaque tranche INSEE, en salariés. La dernière n'a pas de borne haute : le double de la basse.
     *
     * @var array<string, array{0: int, 1: int}>
     */
    public const BORNES = [
        '01' => [1, 2],
        '02' => [3, 5],
        '03' => [6, 9],
        '11' => [10, 19],
        '12' => [20, 49],
        '21' => [50, 99],
        '22' => [100, 199],
        '31' => [200, 249],
        '32' => [250, 499],
        '41' => [500, 999],
        '42' => [1000, 1999],
        '51' => [2000, 4999],
        '52' => [5000, 9999],
        '53' => [10000, 20000],
    ];

    public static function estimer(EntrepriseValorisee $entreprise, NafService $naf): ?Estimation
    {
        $code = trim((string) $entreprise->tranche);

        if (! TrancheEffectif::hasDeclaredStaff($code) || ! isset(self::BORNES[$code])) {
            return null;
        }

        [$bas, $haut] = self::BORNES[$code];
        // La valeur approchée de l'ancien code n'est pas toujours dans sa tranche (200 à 249 : 300) : elle est ramenée dedans.
        $approche = min(max(TrancheEffectif::approxHeadcount($code), $bas), $haut);
        $prix = $naf->prixParEmploye($entreprise->codeNaf);
        $sante = Coefficients::santeEffectif($entreprise->sante);
        $difficultes = Coefficients::difficultes($entreprise->raisons);
        $valeur = fn (int $salaries): int => min((int) round($salaries * $prix * $sante * $difficultes), Coefficients::PLAFOND);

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
