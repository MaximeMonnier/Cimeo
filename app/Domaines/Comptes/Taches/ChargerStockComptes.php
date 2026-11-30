<?php

namespace App\Domaines\Comptes\Taches;

use App\Domaines\Commun\AppelsExternes\InpiFichiers\StockInpi;
use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Commun\Regles\PerimetreSuivi;
use App\Domaines\Commun\Taches\TacheStockInpi;
use App\Domaines\Comptes\Ecriture\Bilan;
use App\Domaines\Comptes\Regles\CompteMalForme;
use App\Domaines\Comptes\Regles\ExerciceRetenu;
use App\Domaines\Comptes\Regles\LiasseInpi;
use Carbon\CarbonInterface;

/**
 * Charge le bilan (total du bilan, capitaux propres) du stock des comptes annuels de l'INPI
 * (ADR-015, § Fichiers de l'INPI) pour les SIREN du périmètre suivi, un exercice par année.
 */
final class ChargerStockComptes extends TacheStockInpi
{
    /** Comptes par lot : une lecture du périmètre et une des exercices par lot. */
    private const LOT = 1000;

    protected $signature = 'comptes:charger-stock-inpi {--minutes=120 : durée au plus d\'un passage, en minutes}';

    protected $description = 'Charge le bilan du stock des comptes annuels de l\'INPI, quand un stock nouveau paraît';

    private int $nonLus = 0;

    private int $horsPerimetre = 0;

    private int $sirenMalForme = 0;

    protected function executer(): void
    {
        $this->nonLus = 0;
        $this->horsPerimetre = 0;
        $this->sirenMalForme = 0;

        parent::executer();
    }

    protected function prefixe(): string
    {
        return StockInpi::COMPTES_ANNUELS;
    }

    protected function lireEntree(iterable $fiches, CarbonInterface $le): void
    {
        $lot = [];

        foreach ($fiches as $compte) {
            try {
                $liasse = LiasseInpi::depuis($compte);
            } catch (CompteMalForme $erreur) {
                $this->echec($erreur);

                continue;
            }

            if ($liasse === null) {
                $this->nonLus++;

                continue;
            }

            $lot[] = $liasse;

            if (count($lot) === self::LOT) {
                $this->ecrireLot($lot, $le);
                $lot = [];
            }
        }

        if ($lot !== []) {
            $this->ecrireLot($lot, $le);
        }
    }

    protected function decomptes(): array
    {
        return [
            "comptes sans bilan à écrire (supprimés, confidentiels, autre liasse, sans montant) : {$this->nonLus}",
            "comptes hors du périmètre suivi ou au SIREN mal formé : {$this->horsPerimetre}",
            "SIREN mal formés : {$this->sirenMalForme}",
        ];
    }

    /**
     * @param  list<LiasseInpi>  $lot
     */
    private function ecrireLot(array $lot, CarbonInterface $le): void
    {
        $suivis = PerimetreSuivi::parmi(array_map(static fn (LiasseInpi $liasse): string => $liasse->siren, $lot));
        $valides = [];

        // Un SIREN mal formé n'a pas d'entreprise : compté à part, sans faire échouer la tâche, comme le jeu des ratios.
        foreach ($suivis as $siren) {
            try {
                $valides[Rattachement::valider($siren)] = true;
            } catch (SirenInvalide) {
                $this->sirenMalForme++;
            }
        }

        $aEcrire = array_values(array_filter($lot, static fn (LiasseInpi $liasse): bool => isset($valides[$liasse->siren])));
        $this->horsPerimetre += count($lot) - count($aEcrire);
        $entreprises = Rattachement::correspondances(array_map(strval(...), array_keys($valides)));

        $this->traite(Bilan::ecrire(ExerciceRetenu::retenir($aEcrire), $entreprises, $le));
    }
}
