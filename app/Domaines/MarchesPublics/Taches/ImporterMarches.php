<?php

namespace App\Domaines\MarchesPublics\Taches;

use App\Domaines\Commun\AppelsExternes\DataGouv\DataGouvConnecteur;
use App\Domaines\Commun\AppelsExternes\DataGouv\FichiersSirene;
use App\Domaines\Commun\AppelsExternes\DataGouv\TelechargerFichier;
use App\Domaines\Commun\AppelsExternes\Porte;
use App\Domaines\Commun\Taches\Tache;
use App\Domaines\MarchesPublics\Ecriture\Marches;
use App\Domaines\MarchesPublics\Regles\LigneMarche;
use App\Models\Company;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Reconstruit chaque semaine, depuis le fichier consolidé des DECP de data.gouv.fr (`.csv.gz`), les
 * marchés publics des entreprises de `companies` (ADR-017) : fichier téléchargé par la porte, lu en
 * flux sans le décompresser sur le disque, fondu par marché et par titulaire dans une table jumelle,
 * échangée avec `public_contracts` à la fin. Un marché absent du fichier disparaît. Un échec avant
 * l'échange laisse la table en place, et la tâche sort en erreur. Un seul import à la fois, tous
 * conteneurs confondus (store `database`).
 */
final class ImporterMarches extends Tache
{
    public const NOM = 'marches:importer';

    /** Ressource des DECP consolidés : redirige vers `decp.csv.gz` (#483). */
    private const ADRESSE = 'https://www.data.gouv.fr/api/1/datasets/r/22847056-61df-452d-837d-8b8ceadbfc52';

    /** Un fichier compressé, ou un CSV servi tel quel ; une page d'erreur HTML en est écartée. */
    private const TYPES_ACCEPTES = ['application/gzip', 'application/x-gzip', 'application/octet-stream', 'text/csv', 'application/csv'];

    /** Disque temporaire du stock SIRENE, déjà un volume de la production (`docker-compose.prod.yml`). */
    private const DOSSIER = 'app/sirene/marches';

    private const VERROU = 'marches:importer';

    /** 4 h : au-delà, un import est tenu pour mort et le verrou libéré. */
    private const VERROU_SECONDES = 14400;

    /** Lignes fondues et écrites par requête. */
    private const LOT = 500;

    /** Deux premiers octets d'un fichier gzip. */
    private const SIGNATURE_GZIP = "\x1f\x8b";

    /** Octets compressés décompressés à la fois par le contrôle du fichier. */
    private const MORCEAU_OCTETS = 1_048_576;

    protected $signature = self::NOM.'
        {--forcer-echange : Échange même si le fichier compte moins de la moitié des marchés en place (à lancer une fois, à la main, si une table gonflée de doublons bloque l\'échange)}';

    protected $description = 'Reconstruit les marchés publics depuis le fichier consolidé des DECP de data.gouv.fr';

    public function __construct(
        private readonly Porte $porte,
        private readonly Marches $marches,
    ) {
        parent::__construct();
    }

    protected function executer(): void
    {
        $this->sousVerrou(self::VERROU, self::VERROU_SECONDES, $this->importer(...));
    }

    private function importer(): void
    {
        $this->marches->reprendreEchange();

        $chemin = storage_path(self::DOSSIER.'/decp.csv.gz');

        try {
            $this->porte->telecharger(FichiersSirene::SERVICE_FICHIERS, new DataGouvConnecteur, new TelechargerFichier(self::ADRESSE), $chemin, self::TYPES_ACCEPTES);
            $this->lire($chemin);
        } finally {
            File::delete([$chemin, $chemin.'.partiel']);
        }
    }

    /**
     * `gzopen` lit aussi, tel quel, un fichier qui n'est pas compressé.
     */
    private function lire(string $chemin): void
    {
        $this->verifierCompression($chemin);

        $fichier = gzopen($chemin, 'rb');

        if ($fichier === false) {
            throw new RuntimeException("Fichier illisible : {$chemin}");
        }

        try {
            $this->fondre($fichier);
        } finally {
            gzclose($fichier);
        }
    }

    /**
     * Décompresse une fois le fichier en entier, sans rien garder, avant de le lire : `gzopen` ne
     * contrôle pas l'empreinte du gzip, et un fichier abîmé se lirait en lignes illisibles jusqu'au
     * bout, sans erreur, un fichier coupé comme un fichier fini. Un fichier non compressé passe.
     */
    private function verifierCompression(string $chemin): void
    {
        $fichier = fopen($chemin, 'rb');

        if ($fichier === false) {
            throw new RuntimeException("Fichier illisible : {$chemin}");
        }

        try {
            if (fread($fichier, 2) !== self::SIGNATURE_GZIP) {
                return;
            }

            rewind($fichier);
            $contexte = inflate_init(ZLIB_ENCODING_GZIP);

            while (! feof($fichier)) {
                $morceau = fread($fichier, self::MORCEAU_OCTETS);

                if ($morceau === false || inflate_add($contexte, $morceau, ZLIB_SYNC_FLUSH) === false) {
                    throw new RuntimeException('Fichier compressé abîmé : décompression refusée');
                }
            }

            if (inflate_get_status($contexte) !== ZLIB_STREAM_END) {
                throw new RuntimeException('Fichier compressé coupé avant sa fin');
            }
        } finally {
            fclose($fichier);
        }
    }

    /**
     * @param  resource  $fichier
     */
    private function fondre($fichier): void
    {
        $premiere = fgets($fichier);

        if ($premiere === false) {
            throw new RuntimeException('Fichier vide');
        }

        $premiere = ltrim($premiere, "\xEF\xBB\xBF");
        $separateur = substr_count($premiere, ';') > substr_count($premiere, ',') ? ';' : ',';
        $entetes = array_map(trim(...), str_getcsv($premiere, $separateur, '"', ''));
        $colonnes = LigneMarche::colonnes($entetes);

        if ($colonnes === null) {
            throw new RuntimeException('Colonnes DECP non reconnues, en-têtes lus : '.implode(', ', array_slice($entetes, 0, 20)));
        }

        // Les SIREN se lisent d'avance : une requête étroite, pas une requête par ligne du fichier.
        $perimetre = Company::query()->whereNotNull('siren')->where('siren', '!=', '')->pluck('siren')->flip()->all();
        $le = Date::now()->startOfDay()->toImmutable();

        $this->marches->vider();

        $compte = ['lues' => 0, 'gardees' => 0, 'hors_perimetre' => 0, 'uid_ecartes' => 0, 'illisibles' => 0, 'bornees' => 0];
        $initiales = [];
        $lot = [];

        while (($cases = fgetcsv($fichier, 0, $separateur, '"', '')) !== false) {
            $compte['lues']++;

            if (count($cases) !== count($entetes)) {
                $compte['illisibles']++;

                continue;
            }

            $ligne = array_combine($entetes, $cases);
            $siren = LigneMarche::sirenDuTitulaire($ligne, $colonnes);

            if ($siren === null || ! isset($perimetre[$siren])) {
                $compte['hors_perimetre']++;

                continue;
            }

            $marche = LigneMarche::lire($ligne, $colonnes, $siren, $le);

            if ($marche === null) {
                $compte['uid_ecartes']++;

                continue;
            }

            $compte['gardees']++;
            $compte['bornees'] += $marche->bornees;
            $cle = Marches::cle($marche->uid, $siren);
            $initiales[$cle] = ($initiales[$cle] ?? false) || $marche->modificationId === 0;
            $lot[] = $marche;

            if (count($lot) === self::LOT) {
                $this->marches->ecrire($lot);
                $lot = [];
            }
        }

        $this->marches->ecrire($lot);

        $ecrits = $this->marches->ecrits();
        $modificationsSeules = count(array_filter($initiales, fn (bool $initiale): bool => ! $initiale));
        $this->traite($ecrits);
        $this->info("lignes lues : {$compte['lues']}, gardées : {$compte['gardees']}, hors périmètre : {$compte['hors_perimetre']}, uid écartés : {$compte['uid_ecartes']}, lignes illisibles : {$compte['illisibles']}, valeurs bornées : {$compte['bornees']}, modifications seules : {$modificationsSeules}, marchés écrits : {$ecrits}");

        $this->marches->echanger(controlerTaille: ! $this->option('forcer-echange'));
    }
}
