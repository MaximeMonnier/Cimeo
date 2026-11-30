<?php

namespace App\Domaines\Dirigeants\Taches;

use App\Domaines\Commun\AppelsExternes\InpiFichiers\StockInpi;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Commun\Regles\PerimetreSuivi;
use App\Domaines\Commun\Taches\TacheStockInpi;
use App\Domaines\Dirigeants\Ecriture\EcritureDirigeants;
use App\Domaines\Dirigeants\Regles\BilanDesFiches;
use App\Domaines\Dirigeants\Regles\FicheMalFormee;
use App\Domaines\Dirigeants\Regles\FicheRne;
use App\Models\RneEntreprise;
use Carbon\CarbonInterface;

/**
 * Charge les dirigeants, le capital et l'opposition du stock des formalités du RNE (ADR-015,
 * § Fichiers de l'INPI) pour les SIREN du périmètre suivi, par les mêmes règles et la même
 * écriture que l'API. Un SIREN que l'API a relu depuis la date du stock n'est pas réécrit : le
 * stock est plus ancien que cette lecture.
 */
final class ChargerStockRne extends TacheStockInpi
{
    /** Fiches par lot : une lecture du périmètre et une des lectures de l'API par lot. */
    private const LOT = 1000;

    protected $signature = 'dirigeants:charger-stock-rne {--minutes=120 : durée au plus d\'un passage, en minutes}';

    protected $description = 'Charge les dirigeants du stock des formalités de l\'INPI, quand un stock nouveau paraît';

    private BilanDesFiches $fiches;

    private int $horsPerimetre = 0;

    private int $relues = 0;

    protected function executer(): void
    {
        $this->fiches = new BilanDesFiches;
        $this->horsPerimetre = 0;
        $this->relues = 0;

        parent::executer();
    }

    protected function prefixe(): string
    {
        return StockInpi::FORMALITES;
    }

    protected function lireEntree(iterable $fiches, CarbonInterface $le): void
    {
        $lot = [];

        foreach ($fiches as $fiche) {
            $lot[] = $fiche;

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
            ...$this->fiches->lignes(),
            "fiches hors du périmètre suivi : {$this->horsPerimetre}",
            "SIREN relus par l'API depuis le stock, gardés : {$this->relues}",
        ];
    }

    /**
     * @param  list<mixed>  $lot
     */
    private function ecrireLot(array $lot, CarbonInterface $le): void
    {
        $parSiren = [];

        foreach ($lot as $fiche) {
            $siren = is_array($fiche) ? data_get($fiche, 'formality.siren') : null;

            if (! is_string($siren)) {
                $this->echec('Fiche du stock sans formality.siren');

                continue;
            }

            $parSiren[$siren] = $fiche;
        }

        // Clés numériques d'un tableau PHP : rendues en texte, comme les SIREN lus.
        $sirens = array_map(strval(...), array_keys($parSiren));
        $suivis = PerimetreSuivi::parmi($sirens);
        $this->horsPerimetre += count($sirens) - count($suivis);
        $relues = array_flip(RneEntreprise::query()
            ->whereIn('siren', $suivis)
            ->where('rne_maj_le', '>=', $le)
            ->pluck('siren')
            ->all());

        foreach ($suivis as $siren) {
            if (isset($relues[$siren])) {
                $this->relues++;

                continue;
            }

            $this->ecrire($siren, $parSiren[$siren], $le);
        }
    }

    /**
     * @param  array<array-key, mixed>  $fiche
     */
    private function ecrire(string $siren, array $fiche, CarbonInterface $le): void
    {
        try {
            $lue = FicheRne::depuis($fiche);
            EcritureDirigeants::ecrire($siren, $lue, $le);
        } catch (FicheMalFormee $erreur) {
            $this->echec($erreur, ['siren' => $siren]);

            return;
        } catch (SirenInvalide) {
            $this->fiches->sirenMalForme();

            return;
        }

        $this->fiches->lue($lue);
        $this->traite();
    }
}
