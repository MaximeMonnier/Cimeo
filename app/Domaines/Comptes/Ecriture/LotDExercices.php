<?php

namespace App\Domaines\Comptes\Ecriture;

use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Commun\Regles\PerimetreSuivi;
use App\Domaines\Comptes\Regles\ExerciceLu;
use App\Domaines\Comptes\Regles\ExerciceRetenu;

/**
 * Les exercices d'un lot lu dans une source des comptes, prêts à écrire (ADR-015) : ceux du
 * périmètre suivi dont le SIREN est valide, un par année (`ExerciceRetenu`), avec l'entreprise de
 * chaque SIREN. Une lecture du périmètre et une des entreprises par lot, pour toute source.
 *
 * @template T of ExerciceLu
 */
final readonly class LotDExercices
{
    /**
     * @param  array<string, T>  $exercices  retenus, par clé `siren|année`
     * @param  array<int|string, int>  $entreprises  id de l'entreprise, par SIREN (`Rattachement::correspondances()`)
     * @param  int  $horsPerimetre  exercices du lot dont le SIREN n'est pas suivi
     * @param  int  $sirenMalFormes  SIREN suivis que `Rattachement::valider()` refuse : sans entreprise, comptés à part sans échec
     */
    private function __construct(
        public array $exercices,
        public array $entreprises,
        public int $horsPerimetre,
        public int $sirenMalFormes,
    ) {}

    /**
     * @template U of ExerciceLu
     *
     * @param  list<U>  $lot
     * @return self<U>
     */
    public static function depuis(array $lot): self
    {
        $suivis = PerimetreSuivi::parmi(array_map(static fn (ExerciceLu $exercice): string => $exercice->siren, $lot));
        $valides = [];
        $malFormes = 0;

        foreach ($suivis as $siren) {
            try {
                $valides[Rattachement::valider($siren)] = true;
            } catch (SirenInvalide) {
                $malFormes++;
            }
        }

        $suivis = array_flip($suivis);

        return new self(
            ExerciceRetenu::retenir(array_values(array_filter($lot, static fn (ExerciceLu $exercice): bool => isset($valides[$exercice->siren])))),
            // Clés numériques d'un tableau PHP : rendues en texte, comme les SIREN lus.
            Rattachement::correspondances(array_map(strval(...), array_keys($valides))),
            count(array_filter($lot, static fn (ExerciceLu $exercice): bool => ! isset($suivis[$exercice->siren]))),
            $malFormes,
        );
    }
}
