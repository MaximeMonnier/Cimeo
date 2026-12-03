<?php

namespace App\Domaines\Scores\Regles;

/**
 * Le compte, par rang de note et par niveau, des entreprises de la population et de celles qui ont vendu dans
 * l'horizon (ADR-016) : la part des vendues parmi les 1 %, 5 % et 10 % les mieux notées et à chaque niveau, comparée
 * à celle de la population. Règle pure : la tâche lui donne la note de chaque entreprise de la population.
 *
 * Les notes se regroupent : tout le monde au-dessus de la note où la part voulue est atteinte est pris, avec toute
 * l'égalité à cette note. La part prise peut donc dépasser la part voulue, et la ligne dit la part réellement prise.
 */
final class VerificationDuScoreVendeur
{
    /** Part, en pourcentage de la population, des entreprises les mieux notées que la vérification isole. */
    public const PARTS_LES_MIEUX_NOTEES = [1, 5, 10];

    public const POPULATION = 'population';

    /** @var array<int, array{porteurs: int, vendues: int}> par note, de 0 à 100 */
    private array $parNote = [];

    /** @var array<string, array{porteurs: int, vendues: int}> par niveau */
    private array $parNiveau = [];

    public function ajouter(int $note, string $niveau, bool $vendue): void
    {
        $this->parNote[$note] ??= ['porteurs' => 0, 'vendues' => 0];
        $this->parNote[$note]['porteurs']++;
        $this->parNote[$note]['vendues'] += $vendue ? 1 : 0;

        $this->parNiveau[$niveau] ??= ['porteurs' => 0, 'vendues' => 0];
        $this->parNiveau[$niveau]['porteurs']++;
        $this->parNiveau[$niveau]['vendues'] += $vendue ? 1 : 0;
    }

    /**
     * La population, puis les mieux notées, puis chaque niveau du plus haut au plus bas ; une part ou un niveau
     * sans entreprise a `porteurs` à 0 et ni taux ni rapport.
     *
     * @return list<array{groupe: string, note_minimale: int|null, porteurs: int, part: float|null, vendues: int, taux: float|null, rapport: float|null}>
     */
    public function lignes(): array
    {
        $population = $this->somme($this->parNote);
        $tauxDePopulation = self::taux($population);
        $lignes = [self::ligne(self::POPULATION, null, $population, $population, $tauxDePopulation)];

        foreach (self::PARTS_LES_MIEUX_NOTEES as $part) {
            [$prises, $noteMinimale] = $this->lesMieuxNotees($population['porteurs'], $part);
            $lignes[] = self::ligne("{$part} % les mieux notées", $noteMinimale, $prises, $population, $tauxDePopulation);
        }

        foreach ([ScoreVendeur::TRES_PROBABLE, ScoreVendeur::PROBABLE, ScoreVendeur::POSSIBLE, ScoreVendeur::FAIBLE] as $niveau) {
            $lignes[] = self::ligne("niveau {$niveau}", $this->noteMinimaleDuNiveau($niveau), $this->parNiveau[$niveau] ?? ['porteurs' => 0, 'vendues' => 0], $population, $tauxDePopulation);
        }

        return $lignes;
    }

    /**
     * @return array{0: array{porteurs: int, vendues: int}, 1: int|null} les entreprises prises et la plus basse note prise
     */
    private function lesMieuxNotees(int $population, int $part): array
    {
        $voulues = (int) ceil($population * $part / 100);
        $prises = ['porteurs' => 0, 'vendues' => 0];
        $noteMinimale = null;

        krsort($this->parNote);

        foreach ($this->parNote as $note => $compte) {
            if ($prises['porteurs'] >= $voulues) {
                break;
            }

            $prises['porteurs'] += $compte['porteurs'];
            $prises['vendues'] += $compte['vendues'];
            $noteMinimale = $note;
        }

        return [$prises, $noteMinimale];
    }

    private function noteMinimaleDuNiveau(string $niveau): ?int
    {
        return isset($this->parNiveau[$niveau]) ? ScoreVendeur::BORNES[$niveau] ?? 0 : null;
    }

    /**
     * @param  array<int, array{porteurs: int, vendues: int}>  $comptes
     * @return array{porteurs: int, vendues: int}
     */
    private function somme(array $comptes): array
    {
        return [
            'porteurs' => array_sum(array_column($comptes, 'porteurs')),
            'vendues' => array_sum(array_column($comptes, 'vendues')),
        ];
    }

    /**
     * @param  array{porteurs: int, vendues: int}  $compte
     * @param  array{porteurs: int, vendues: int}  $population
     * @return array{groupe: string, note_minimale: int|null, porteurs: int, part: float|null, vendues: int, taux: float|null, rapport: float|null}
     */
    private static function ligne(string $groupe, ?int $noteMinimale, array $compte, array $population, ?float $tauxDePopulation): array
    {
        $taux = self::taux($compte);

        return [
            'groupe' => $groupe,
            'note_minimale' => $noteMinimale,
            'porteurs' => $compte['porteurs'],
            'part' => $population['porteurs'] === 0 ? null : $compte['porteurs'] / $population['porteurs'],
            'vendues' => $compte['vendues'],
            'taux' => $taux,
            'rapport' => $taux === null || $tauxDePopulation === null || $tauxDePopulation === 0.0 ? null : $taux / $tauxDePopulation,
        ];
    }

    /**
     * @param  array{porteurs: int, vendues: int}  $compte
     */
    private static function taux(array $compte): ?float
    {
        return $compte['porteurs'] === 0 ? null : $compte['vendues'] / $compte['porteurs'];
    }
}
