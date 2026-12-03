<?php

namespace App\Domaines\Scores\Regles\Valorisation;

use App\Models\FinancialData;
use App\Services\NafService;
use Carbon\CarbonImmutable;

/**
 * La valorisation sur les comptes : le dernier exercice clos qui donne une base, du plus récent au plus ancien. Un
 * exercice clos depuis moins de 24 mois donne la base `comptes_recents`, un plus ancien `comptes_anciens`, avec le
 * coefficient d'âge du bilan. Sur un exercice, le chiffre d'affaires × le multiple du secteur, ajusté de la santé, de la
 * rentabilité, de la croissance et des difficultés ; sans chiffre d'affaires exploitable, les capitaux propres positifs
 * × la qualité des actifs du secteur × la part récupérable selon la santé. Règle pure.
 */
final class BaseComptes
{
    /** Un exercice clos depuis moins de ce nombre de mois est récent. */
    public const FENETRE_EN_MOIS = 24;

    private const MARGE_CHIFFRE_AFFAIRES = 0.25;

    private const MARGE_CAPITAUX = 0.30;

    public static function estimer(EntrepriseValorisee $entreprise, CarbonImmutable $au, NafService $naf): ?Estimation
    {
        $exercices = self::clos($entreprise->exercices, $au);

        foreach ($exercices as $rang => $exercice) {
            $estimation = self::sur($exercice, $exercices[$rang + 1] ?? null, $entreprise, $au, $naf);

            if ($estimation !== null) {
                return $estimation;
            }
        }

        return null;
    }

    /**
     * Les exercices clos au plus tard à la date, du plus récent au plus ancien.
     *
     * @param  iterable<FinancialData>  $exercices
     * @return list<FinancialData>
     */
    private static function clos(iterable $exercices, CarbonImmutable $au): array
    {
        $clos = [];

        foreach ($exercices as $exercice) {
            if ($exercice->fiscal_year_end !== null && $exercice->fiscal_year_end->toDateString() <= $au->toDateString()) {
                $clos[] = $exercice;
            }
        }

        usort($clos, fn (FinancialData $a, FinancialData $b): int => [$b->fiscal_year_end->toDateString(), $b->id] <=> [$a->fiscal_year_end->toDateString(), $a->id]);

        return $clos;
    }

    private static function sur(FinancialData $exercice, ?FinancialData $precedent, EntrepriseValorisee $entreprise, CarbonImmutable $au, NafService $naf): ?Estimation
    {
        $recent = $exercice->fiscal_year_end->toDateString() > $au->subMonths(self::FENETRE_EN_MOIS)->toDateString();
        $age = $recent ? 1.0 : Coefficients::ageDuBilan($au->year - $exercice->fiscal_year_end->year);
        $chiffreAffaires = $exercice->revenue;

        if ($chiffreAffaires !== null && $chiffreAffaires >= Coefficients::CA_MIN && $chiffreAffaires <= Coefficients::CA_MAX) {
            return self::surChiffreAffaires($exercice, $precedent, $chiffreAffaires, $recent, $age, $entreprise, $naf);
        }

        $capitaux = $exercice->equity;

        if ($capitaux !== null && $capitaux > 0 && $capitaux <= Coefficients::CAPITAUX_MAX) {
            return self::surCapitaux($exercice, $capitaux, $recent, $age, $entreprise, $naf);
        }

        return null;
    }

    private static function surChiffreAffaires(FinancialData $exercice, ?FinancialData $precedent, int $chiffreAffaires, bool $recent, float $age, EntrepriseValorisee $entreprise, NafService $naf): Estimation
    {
        $multiple = $naf->multipleCa($entreprise->codeNaf);
        $sante = Coefficients::santeChiffreAffaires($entreprise->sante);
        $rentabilite = Coefficients::rentabilite($exercice->profit, $chiffreAffaires);
        $croissance = Coefficients::croissance($chiffreAffaires, $precedent?->revenue);
        $difficultes = Coefficients::difficultes($entreprise->raisons);
        $theorique = (int) round($chiffreAffaires * $multiple * $sante * $rentabilite * $croissance * $difficultes * $age);

        return self::estimation(
            $recent,
            $theorique,
            self::MARGE_CHIFFRE_AFFAIRES,
            // Un chiffre d'affaires sans résultat est une base partielle.
            $recent && $exercice->profit !== null ? 'high' : 'medium',
            'multiples_ca',
            "chiffre d'affaires de ".Valorisation::euros($chiffreAffaires)." × multiple du secteur {$multiple}, ajusté de la santé, de la rentabilité, de la croissance et des difficultés",
            $exercice,
            [
                'chiffre_affaires' => $chiffreAffaires,
                'secteur' => $entreprise->codeNaf,
                'multiple_sectoriel' => $multiple,
                'coefficient_sante' => $sante,
                'ajustement_rentabilite' => $rentabilite,
                'ajustement_croissance' => $croissance,
                'ajustement_difficultes' => $difficultes,
                'coefficient_age' => $age,
            ],
        );
    }

    private static function surCapitaux(FinancialData $exercice, int $capitaux, bool $recent, float $age, EntrepriseValorisee $entreprise, NafService $naf): Estimation
    {
        $qualite = $naf->qualiteActifs($entreprise->codeNaf);
        $realisation = Coefficients::santeCapitaux($entreprise->sante);
        $theorique = (int) round($capitaux * $qualite * $realisation * $age);

        return self::estimation(
            $recent,
            $theorique,
            self::MARGE_CAPITAUX,
            'medium',
            'patrimoniale',
            'capitaux propres de '.Valorisation::euros($capitaux)." × qualité des actifs du secteur {$qualite}, ajusté de la santé",
            $exercice,
            [
                'capitaux_propres' => $capitaux,
                'secteur' => $entreprise->codeNaf,
                'qualite_actifs' => $qualite,
                'coefficient_realisation' => $realisation,
                'coefficient_age' => $age,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private static function estimation(bool $recent, int $theorique, float $marge, string $confiance, string $methode, string $calcul, FinancialData $exercice, array $details): Estimation
    {
        $mediane = Coefficients::plafonner($theorique);
        $cloture = $exercice->fiscal_year_end->toDateString();
        $titre = $recent ? 'Comptes récents' : 'Comptes anciens, avec le coefficient d\'âge du bilan';
        $plafond = $theorique > Coefficients::PLAFOND ? ', plafonnée à '.Valorisation::euros(Coefficients::PLAFOND) : '';

        return new Estimation(
            $recent ? Valorisation::COMPTES_RECENTS : Valorisation::COMPTES_ANCIENS,
            (int) round($mediane * (1 - $marge)),
            $mediane,
            Coefficients::plafonner((int) round($mediane * (1 + $marge))),
            $confiance,
            [$methode],
            "{$titre} (exercice clos le {$cloture}) : {$calcul} ; fourchette de ±".(int) round($marge * 100)." %{$plafond}.",
            ['exercice_clos_le' => $cloture, 'plafonnee' => $theorique > Coefficients::PLAFOND] + $details,
        );
    }
}
