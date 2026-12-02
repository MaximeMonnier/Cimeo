<?php

namespace App\Domaines\Scores\Regles\Signaux;

/**
 * Le compte, par signal et par palier, des entreprises porteuses et de celles qui ont vendu dans
 * l'horizon (ADR-016). Règle pure : la tâche lui donne les paliers de chaque entreprise de la population.
 */
final class MesureDesSignaux
{
    public const POPULATION = 'population';

    /** @var array<string, array{porteurs: int, vendues: int}> */
    private array $comptes = [];

    /**
     * @param  array<string, string>  $paliers  signal → palier de l'entreprise (`Paliers::de()`)
     */
    public function ajouter(array $paliers, bool $vendue): void
    {
        $this->compter(self::POPULATION, $vendue);

        foreach ($paliers as $signal => $palier) {
            $this->compter($signal."\t".$palier, $vendue);
        }
    }

    /**
     * @return list<array{signal: string, palier: string, porteurs: int, vendues: int, taux: float|null, rapport: float|null}>
     *                                                                                                                         la population d'abord, puis chaque palier dans l'ordre des signaux ; le rapport est le taux
     *                                                                                                                         du palier sur celui de la population
     */
    public function lignes(): array
    {
        $population = $this->comptes[self::POPULATION] ?? ['porteurs' => 0, 'vendues' => 0];
        $tauxDePopulation = self::taux($population);
        $lignes = [];

        foreach ($this->comptes as $cle => $compte) {
            [$signal, $palier] = $cle === self::POPULATION ? [self::POPULATION, ''] : explode("\t", $cle, 2);
            $taux = self::taux($compte);

            $lignes[] = $compte + [
                'signal' => $signal,
                'palier' => $palier,
                'taux' => $taux,
                'rapport' => $taux === null || $tauxDePopulation === null || $tauxDePopulation === 0.0 ? null : $taux / $tauxDePopulation,
            ];
        }

        return $lignes;
    }

    private function compter(string $cle, bool $vendue): void
    {
        $this->comptes[$cle] ??= ['porteurs' => 0, 'vendues' => 0];
        $this->comptes[$cle]['porteurs']++;
        $this->comptes[$cle]['vendues'] += $vendue ? 1 : 0;
    }

    /**
     * @param  array{porteurs: int, vendues: int}  $compte
     */
    private static function taux(array $compte): ?float
    {
        return $compte['porteurs'] === 0 ? null : $compte['vendues'] / $compte['porteurs'];
    }
}
