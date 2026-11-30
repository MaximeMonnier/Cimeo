<?php

namespace App\Domaines\Comptes\Taches;

use App\Domaines\Commun\AppelsExternes\Economie\EconomieConnecteur;
use App\Domaines\Commun\AppelsExternes\Economie\FichierDuJeu;
use App\Domaines\Commun\AppelsExternes\Economie\LireJeu;
use App\Domaines\Commun\AppelsExternes\Economie\TelechargerJeu;
use App\Domaines\Commun\AppelsExternes\Porte;
use App\Domaines\Commun\Fichiers\DisqueEntreprises;
use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Commun\Regles\PerimetreSuivi;
use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Comptes\Ecriture\CompteResultat;
use App\Domaines\Comptes\Regles\ExerciceRetenu;
use App\Domaines\Comptes\Regles\LigneRatios;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Charge le compte de résultat du jeu « Ratios financiers BCE / INPI » (ADR-015) : chiffre
 * d'affaires, EBE et résultat net des SIREN du périmètre suivi, un exercice par année. Le jeu
 * n'est lu que lorsque sa date de mise à jour a changé ; son CSV, plus d'un gigaoctet, est
 * téléchargé sur le disque `entreprises`, lu en flux puis supprimé. Un chargement interrompu se
 * refait en entier : ses écritures n'écrivent rien de plus sur un exercice inchangé.
 */
final class ChargerRatios extends Tache
{
    private const CHEMIN = 'ratios/ratios_inpi_bce.csv';

    /** Lignes du fichier par lot : une lecture du périmètre et une des entreprises par lot (#530). */
    private const TAILLE_LOT = 1000;

    protected $signature = 'comptes:charger-ratios';

    protected $description = 'Charge le compte de résultat du jeu des ratios BCE / INPI, quand le jeu a changé';

    private int $illisibles = 0;

    private int $sirenMalForme = 0;

    public function __construct(private readonly Porte $porte)
    {
        parent::__construct();
    }

    public function chaine(): ?string
    {
        return 'nuit';
    }

    /**
     * Après la qualification, et après le chargement du stock SIRENE : un chargement du jeu (6,8 millions
     * de lignes) ne retarde pas l'identité (#534).
     *
     * @return list<string>
     */
    public function apres(): array
    {
        return ['procedures:qualifier-entreprises', 'identite:charger-stock-sirene'];
    }

    protected function executer(): void
    {
        $this->illisibles = 0;
        $this->sirenMalForme = 0;

        // Aucun statut introuvable : la fiche d'un jeu publié doit exister, un 404 est un refus.
        $fiche = $this->porte->envoyer(EconomieConnecteur::SERVICE, new EconomieConnecteur, new LireJeu, [LireJeu::CHAMP_ATTENDU], []);
        $modifie = $fiche->corps['metas']['default']['modified'];

        if (! is_string($modifie) || $modifie === '') {
            $this->echec('date de mise à jour du jeu illisible');

            return;
        }

        if ($this->position() === $modifie) {
            $this->info("Jeu du {$modifie} déjà chargé.");

            return;
        }

        $chemin = Storage::disk(DisqueEntreprises::NOM)->path(self::CHEMIN);

        $this->porte->telecharger(
            EconomieConnecteur::SERVICE_FICHIERS,
            new EconomieConnecteur,
            new TelechargerJeu(LigneRatios::CHAMPS),
            $chemin,
            TelechargerJeu::TYPES_ACCEPTES,
        );

        try {
            $this->lire($chemin, Date::parse($modifie));
        } finally {
            File::delete($chemin);
        }

        $this->avancer($modifie);
        $this->info("lignes illisibles : {$this->illisibles}, SIREN mal formés : {$this->sirenMalForme}");
    }

    private function lire(string $chemin, CarbonInterface $le): void
    {
        $lot = [];

        foreach (FichierDuJeu::lignes($chemin, LigneRatios::CHAMPS) as $champs) {
            $ligne = LigneRatios::depuis($champs);

            if ($ligne === null) {
                $this->illisibles++;

                continue;
            }

            $lot[] = $ligne;

            if (count($lot) === self::TAILLE_LOT) {
                $this->ecrireLot($lot, $le);
                $lot = [];
            }
        }

        if ($lot !== []) {
            $this->ecrireLot($lot, $le);
        }
    }

    /**
     * @param  list<LigneRatios>  $lot
     */
    private function ecrireLot(array $lot, CarbonInterface $le): void
    {
        $suivis = PerimetreSuivi::parmi(array_map(static fn (LigneRatios $ligne): string => $ligne->siren, $lot));
        $valides = [];

        // Un SIREN mal formé n'a pas d'entreprise : compté à part, sans faire échouer la tâche.
        foreach ($suivis as $siren) {
            try {
                $valides[Rattachement::valider($siren)] = true;
            } catch (SirenInvalide) {
                $this->sirenMalForme++;
            }
        }

        $entreprises = Rattachement::correspondances(array_map(strval(...), array_keys($valides)));
        $exercices = ExerciceRetenu::retenir(array_filter($lot, static fn (LigneRatios $ligne): bool => isset($valides[$ligne->siren])));

        $this->traite(CompteResultat::ecrire($exercices, $entreprises, $le));
    }
}
