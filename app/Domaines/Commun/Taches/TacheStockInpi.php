<?php

namespace App\Domaines\Commun\Taches;

use App\Domaines\Commun\AppelsExternes\InpiFichiers\ArchiveIllisible;
use App\Domaines\Commun\AppelsExternes\InpiFichiers\ArchiveInpi;
use App\Domaines\Commun\AppelsExternes\InpiFichiers\ClientInpiFichiers;
use App\Domaines\Commun\AppelsExternes\InpiFichiers\StockInpi;
use App\Domaines\Commun\Fichiers\DisqueEntreprises;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use JsonMachine\Exception\JsonMachineException;

/**
 * Charge un stock du serveur de fichiers de l'INPI (ADR-015, § Fichiers de l'INPI) : chaque nuit,
 * un listage ; un stock nouveau est téléchargé sur le disque `entreprises`, lu entrée par entrée,
 * la position (`nom|entrées lues`) posée après chacune, puis supprimé. Un passage s'arrête après
 * `--minutes` ; le suivant reprend à l'entrée d'après. Une entrée illisible est un échec compté,
 * et la lecture passe à la suivante.
 */
abstract class TacheStockInpi extends Tache
{
    private const DOSSIER = 'inpi';

    private const FINI = 'fini';

    /** Fiches par lot passé à `ecrireLot()`. */
    private const LOT = 1000;

    /** 12 h : au-delà, un chargement est tenu pour mort et le verrou libéré. */
    private const VERROU_SECONDES = 43200;

    public function __construct(private readonly ClientInpiFichiers $client)
    {
        parent::__construct();
    }

    /**
     * @return string `StockInpi::FORMALITES` ou `StockInpi::COMPTES_ANNUELS`
     */
    abstract protected function prefixe(): string;

    /**
     * Écrit un lot de fiches d'une entrée de l'archive, datées du jour du stock : une lecture du
     * périmètre et des écritures déjà faites par lot.
     *
     * @param  non-empty-list<mixed>  $fiches  au plus `LOT`, telles que l'archive les donne
     */
    abstract protected function ecrireLot(array $fiches, CarbonInterface $le): void;

    /**
     * @return list<string> les décomptes propres à la tâche, affichés à la fin du passage
     */
    abstract protected function decomptes(): array;

    public function chaine(): ?string
    {
        return 'nuit';
    }

    /**
     * Après la qualification : un stock nouveau ne retarde pas les procédures. Les tâches que
     * `taches:enchainer` range après celle-ci attendent sa lecture la nuit d'un stock nouveau
     * (téléchargement, puis `--minutes` au plus) : retard accepté, un stock ne paraissant que
     * quelques fois par an (ADR-015, § Fichiers de l'INPI).
     *
     * @return list<string>
     */
    public function apres(): array
    {
        return ['procedures:qualifier-entreprises'];
    }

    protected function executer(): void
    {
        $minutes = $this->optionEntiere('minutes', 1);

        if ($minutes === null) {
            $this->echec('--minutes doit être un entier positif');

            return;
        }

        $this->sousVerrou("{$this->getName()}:verrou", self::VERROU_SECONDES, fn () => $this->charger($minutes));

        foreach ($this->decomptes() as $ligne) {
            $this->line($ligne);
        }
    }

    private function charger(int $minutes): void
    {
        $stock = $this->client->plusRecent($this->prefixe());
        [$nom, $lues] = array_pad(explode('|', (string) $this->position(), 2), 2, null);

        if ($nom === $stock->nom && $lues === self::FINI) {
            // Rien à garder : une archive restée d'un passage tué avant sa fin s'en va aussi.
            $this->nettoyer(null);
            $this->info("Stock {$stock->nom} déjà chargé.");

            return;
        }

        // Avant le téléchargement : deux stocks d'un jeu ne tiennent jamais ensemble sur le disque.
        $this->nettoyer($stock->nom);
        $chemin = Storage::disk(DisqueEntreprises::NOM)->path(self::DOSSIER.'/'.$stock->nom);

        if (! $this->client->telecharger($stock, $chemin)) {
            $this->info("Stock {$stock->nom} déjà téléchargé.");
        }

        try {
            $entrees = ArchiveInpi::entrees($chemin);
        } catch (ArchiveIllisible $erreur) {
            // À la bonne taille mais illisible : supprimée, elle sera retéléchargée au passage suivant.
            File::delete($chemin);

            throw $erreur;
        }
        $fin = Date::now()->addMinutes($minutes);

        for ($i = $nom === $stock->nom ? (int) $lues : 0; $i < count($entrees); $i++) {
            if (Date::now()->greaterThanOrEqualTo($fin)) {
                $this->info("Arrêt après {$minutes} min : {$i} entrées lues sur ".count($entrees).'.');

                return;
            }

            try {
                $this->lireEntree(ArchiveInpi::fiches($chemin, $entrees[$i]), $stock->date);
            } catch (ArchiveIllisible|JsonMachineException $erreur) {
                $this->echec($erreur, ['stock' => $stock->nom, 'entree' => $entrees[$i]]);
            }

            $this->avancer("{$stock->nom}|".($i + 1));
        }

        $this->avancer("{$stock->nom}|".self::FINI);
        File::delete($chemin);
        $this->info("Stock {$stock->nom} chargé : ".count($entrees).' entrées.');
    }

    /**
     * Les fiches de l'entrée par lots de `LOT`. Un JSON coupé en cours d'entrée n'emporte pas les
     * fiches déjà lues : le lot commencé s'écrit avant que l'erreur remonte.
     *
     * @param  iterable<mixed>  $fiches
     */
    private function lireEntree(iterable $fiches, CarbonInterface $le): void
    {
        $lot = [];

        try {
            foreach ($fiches as $fiche) {
                $lot[] = $fiche;

                if (count($lot) === self::LOT) {
                    // Vidé avant l'écriture : un lot dont l'écriture lève ne se réécrit pas dans `finally`.
                    [$plein, $lot] = [$lot, []];
                    $this->ecrireLot($plein, $le);
                }
            }
        } finally {
            if ($lot !== []) {
                $this->ecrireLot($lot, $le);
            }
        }
    }

    /**
     * Supprime chaque fichier du jeu sur le disque (archive ou `.partiel`), sauf ceux du stock
     * `$garde` : les archives ne s'accumulent jamais, même après un passage tué en cours de route.
     */
    private function nettoyer(?string $garde): void
    {
        $disque = Storage::disk(DisqueEntreprises::NOM);

        foreach ($disque->files(self::DOSSIER) as $fichier) {
            $nom = basename($fichier);

            if (str_starts_with($nom, $this->prefixe()) && ! in_array($nom, [$garde, "{$garde}.partiel"], true)) {
                $disque->delete($fichier);
            }
        }
    }
}
