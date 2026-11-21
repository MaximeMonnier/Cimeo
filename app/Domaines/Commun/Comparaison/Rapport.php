<?php

namespace App\Domaines\Commun\Comparaison;

/**
 * @phpstan-type Exemple array{0: int|string, 1: ?string, 2: ?string}
 * @phpstan-type Colonne array{identiques: int, differents: int, absents_ancien: int, absents_nouveau: int, exemples: list<Exemple>}
 */
final class Rapport
{
    /** @var array<string, Colonne> */
    private array $colonnes = [];

    private int $clesEnErreur = 0;

    private ?string $premiereErreur = null;

    private ?string $arret = null;

    public function __construct(private readonly int $exemples) {}

    /**
     * @param  array<string, scalar|null>  $ancien
     * @param  array<string, scalar|null>  $nouveau
     */
    public function noterCle(int|string $cle, array $ancien, array $nouveau): void
    {
        foreach (array_keys($ancien + $nouveau) as $colonne) {
            $constat = $this->constat($colonne, $ancien, $nouveau);

            $this->colonnes[$colonne] ??= [
                'identiques' => 0,
                'differents' => 0,
                'absents_ancien' => 0,
                'absents_nouveau' => 0,
                'exemples' => [],
            ];
            $this->colonnes[$colonne][$constat]++;

            if ($constat !== 'identiques' && count($this->colonnes[$colonne]['exemples']) < $this->exemples) {
                $this->colonnes[$colonne]['exemples'][] = [
                    $cle,
                    $this->enChaine($ancien[$colonne] ?? null),
                    $this->enChaine($nouveau[$colonne] ?? null),
                ];
            }
        }
    }

    public function noterErreur(string $message): void
    {
        $this->clesEnErreur++;
        $this->premiereErreur ??= $message;
    }

    /** Comparaison arrêtée avant la fin de l'échantillon, et pourquoi. */
    public function noterArret(string $motif): void
    {
        $this->arret = $motif;
    }

    public function arret(): ?string
    {
        return $this->arret;
    }

    /**
     * @return array<string, Colonne>
     */
    public function colonnes(): array
    {
        return $this->colonnes;
    }

    public function clesEnErreur(): int
    {
        return $this->clesEnErreur;
    }

    public function premiereErreur(): ?string
    {
        return $this->premiereErreur;
    }

    /**
     * @param  array<string, scalar|null>  $ancien
     * @param  array<string, scalar|null>  $nouveau
     */
    private function constat(string $colonne, array $ancien, array $nouveau): string
    {
        return match (true) {
            ! array_key_exists($colonne, $ancien) => 'absents_ancien',
            ! array_key_exists($colonne, $nouveau) => 'absents_nouveau',
            $this->enChaine($ancien[$colonne]) === $this->enChaine($nouveau[$colonne]) => 'identiques',
            default => 'differents',
        };
    }

    private function enChaine(bool|float|int|string|null $valeur): ?string
    {
        return match (true) {
            $valeur === null => null,
            is_bool($valeur) => (string) (int) $valeur,
            default => (string) $valeur,
        };
    }
}
