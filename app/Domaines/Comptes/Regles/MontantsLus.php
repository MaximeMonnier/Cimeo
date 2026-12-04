<?php

namespace App\Domaines\Comptes\Regles;

use Carbon\CarbonInterface;

/**
 * Les montants que Claude a lus dans un bilan, contrôlés avant d'être écrits (ADR-014) : la date de
 * clôture lue est celle du bilan suivi, l'unité est dite, et les montants se rendent en euros. Un
 * montant absent du PDF reste vide : un compte confidentiel ne porte pas le compte de résultat.
 */
final readonly class MontantsLus
{
    /** Un montant de plus de mille milliards d'euros est une unité ou une lecture fausse. */
    private const MONTANT_MAX = 1_000_000_000_000;

    private const UNITES = ['euros' => 1, 'milliers_euros' => 1000];

    public function __construct(
        public ?int $chiffreAffaires,
        public ?int $resultatNet,
        public ?int $totalBilan,
        public ?int $capitauxPropres,
    ) {}

    /**
     * @param  array<array-key, mixed>  $entree  la lecture rendue par `DemandeLecture::lecture()`
     * @return self|null null : date de clôture différente, unité inconnue, montant illisible ou
     *                   hors limites, ou aucun montant lu
     */
    public static function lire(array $entree, CarbonInterface $cloture): ?self
    {
        $lue = $entree['date_cloture'] ?? null;
        $facteur = is_string($entree['unite'] ?? null) ? (self::UNITES[$entree['unite']] ?? null) : null;

        if (! is_string($lue) || $lue !== $cloture->toDateString() || $facteur === null) {
            return null;
        }

        $montants = [];

        foreach (['chiffre_affaires', 'resultat_net', 'total_bilan', 'capitaux_propres'] as $champ) {
            $montant = self::montant($entree[$champ] ?? null, $facteur);

            if ($montant === false) {
                return null;
            }

            $montants[] = $montant;
        }

        [$chiffreAffaires, $resultatNet, $totalBilan, $capitauxPropres] = $montants;

        // Un chiffre d'affaires et un total du bilan négatifs sont une lecture fausse ; un résultat et des capitaux, non.
        if (($chiffreAffaires ?? 0) < 0 || ($totalBilan ?? 0) < 0 || $montants === [null, null, null, null]) {
            return null;
        }

        return new self($chiffreAffaires, $resultatNet, $totalBilan, $capitauxPropres);
    }

    /**
     * @return array<string, int> par colonne de `financial_data`, les montants lus seulement
     */
    public function parColonne(): array
    {
        return array_filter([
            'revenue' => $this->chiffreAffaires,
            'profit' => $this->resultatNet,
            'total_assets' => $this->totalBilan,
            'equity' => $this->capitauxPropres,
        ], static fn (?int $montant): bool => $montant !== null);
    }

    /**
     * @return int|false|null null : montant absent ; false : montant illisible ou hors limites
     */
    private static function montant(mixed $valeur, int $facteur): int|false|null
    {
        if ($valeur === null) {
            return null;
        }

        if ((! is_int($valeur) && ! is_float($valeur)) || ! is_finite((float) $valeur)) {
            return false;
        }

        $euros = round($valeur * $facteur);

        return abs($euros) > self::MONTANT_MAX ? false : (int) $euros;
    }
}
