<?php

namespace App\Domaines\Comptes\Taches;

use App\Domaines\Commun\AppelsExternes\InpiFichiers\StockInpi;
use App\Domaines\Commun\Regles\PerimetreSuivi;
use App\Domaines\Commun\Taches\TacheStockInpi;
use App\Domaines\Comptes\Ecriture\Bilan;
use App\Domaines\Comptes\Ecriture\LotDExercices;
use App\Domaines\Comptes\Regles\CompteMalForme;
use App\Domaines\Comptes\Regles\LiasseInpi;
use Carbon\CarbonInterface;

/**
 * Charge le bilan (total du bilan, capitaux propres) du stock des comptes annuels de l'INPI
 * (ADR-015, § Fichiers de l'INPI) pour les SIREN du périmètre suivi, un exercice par année.
 */
final class ChargerStockComptes extends TacheStockInpi
{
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

    /**
     * Le périmètre suivi d'abord, comme pour le stock du RNE : un compte mal formé d'une entreprise
     * qu'on ne suit pas est ignoré, pas compté en échec. Un compte sans SIREN en est un.
     */
    protected function ecrireLot(array $fiches, CarbonInterface $le): void
    {
        $parSiren = [];

        foreach ($fiches as $compte) {
            $siren = is_array($compte) ? ($compte['siren'] ?? null) : null;

            if (! is_string($siren)) {
                $this->echec(new CompteMalForme);

                continue;
            }

            $parSiren[$siren][] = $compte;
        }

        // Clés numériques d'un tableau PHP : rendues en texte, comme les SIREN lus.
        $sirens = array_map(strval(...), array_keys($parSiren));
        $suivis = PerimetreSuivi::parmi($sirens);
        $estSuivi = array_flip($suivis);
        $lot = [];

        foreach ($sirens as $siren) {
            if (! isset($estSuivi[$siren])) {
                $this->horsPerimetre += count($parSiren[$siren]);
            }
        }

        foreach ($suivis as $siren) {
            foreach ($parSiren[$siren] as $compte) {
                $liasse = $this->liasse($compte);

                if ($liasse !== null) {
                    $lot[] = $liasse;
                }
            }
        }

        if ($lot !== []) {
            $this->ecrireLiasses($lot, $le);
        }
    }

    private function liasse(mixed $compte): ?LiasseInpi
    {
        try {
            $liasse = LiasseInpi::depuis($compte);
        } catch (CompteMalForme $erreur) {
            $this->echec($erreur);

            return null;
        }

        if ($liasse === null) {
            $this->nonLus++;
        }

        return $liasse;
    }

    protected function decomptes(): array
    {
        return [
            "comptes sans bilan à écrire (supprimés, confidentiels, autre liasse, sans montant) : {$this->nonLus}",
            "comptes hors du périmètre suivi : {$this->horsPerimetre}",
            "SIREN mal formés : {$this->sirenMalForme}",
        ];
    }

    /**
     * @param  non-empty-list<LiasseInpi>  $lot
     */
    private function ecrireLiasses(array $lot, CarbonInterface $le): void
    {
        // Le lot ne porte que des SIREN suivis : seuls les SIREN mal formés restent à compter.
        $exercices = LotDExercices::depuis($lot);
        $this->sirenMalForme += $exercices->sirenMalFormes;

        $this->traite(Bilan::ecrire($exercices->exercices, $exercices->entreprises, $le));
    }
}
