<?php

namespace Tests\Support;

use App\Domaines\Commun\AppelsExternes\DataGouv\LireJeuSirene;
use App\Domaines\Commun\AppelsExternes\DataGouv\TelechargerFichier;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use ZipArchive;

/**
 * Archives d'essai au format des fichiers mensuels de l'INSEE : un seul CSV dans un zip, en-tête
 * aux noms de variables du dessin 3.11. Les valeurs par défaut décrivent une SAS active, diffusible,
 * non employeuse, siège à Paris. Porte aussi la préparation commune des tests qui chargent le fichier
 * mensuel : stockage temporaire, faux serveur data.gouv.fr, appel de la tâche de chargement.
 */
final class FichierSireneEssai
{
    /**
     * @param  array<string, string>  $remplace
     * @return array<string, string>
     */
    public static function uniteLegale(array $remplace = []): array
    {
        return $remplace + [
            'siren' => '123456789',
            'statutDiffusionUniteLegale' => 'O',
            'dateCreationUniteLegale' => '2010-05-01',
            'sigleUniteLegale' => '',
            'prenomUsuelUniteLegale' => '',
            'trancheEffectifsUniteLegale' => 'NN',
            'anneeEffectifsUniteLegale' => '',
            'dateDernierTraitementUniteLegale' => '2024-03-22T14:26:51.000',
            'categorieEntreprise' => 'PME',
            'etatAdministratifUniteLegale' => 'A',
            'dateDebut' => '2010-05-01',
            'nomUniteLegale' => '',
            'nomUsageUniteLegale' => '',
            'denominationUniteLegale' => 'ALPHA',
            'categorieJuridiqueUniteLegale' => '5710',
            'activitePrincipaleUniteLegale' => '62.01Z',
            'nomenclatureActivitePrincipaleUniteLegale' => 'NAFRev2',
            'activitePrincipaleNAF25UniteLegale' => '62.10A',
            'nicSiegeUniteLegale' => '00012',
            'economieSocialeSolidaireUniteLegale' => 'N',
            'societeMissionUniteLegale' => 'N',
            'caractereEmployeurUniteLegale' => '',
        ];
    }

    /**
     * @param  array<string, string>  $remplace
     * @return array<string, string>
     */
    public static function etablissement(array $remplace = []): array
    {
        $siren = $remplace['siren'] ?? '123456789';

        return $remplace + [
            'siren' => $siren,
            'nic' => '00012',
            'siret' => $siren.'00012',
            'etablissementSiege' => 'true',
            'complementAdresseEtablissement' => '',
            'numeroVoieEtablissement' => '12',
            'indiceRepetitionEtablissement' => '',
            'typeVoieEtablissement' => 'RUE',
            'libelleVoieEtablissement' => 'DE LA PAIX',
            'codePostalEtablissement' => '75002',
            'libelleCommuneEtablissement' => 'PARIS',
            'codeCommuneEtablissement' => '75102',
            'enseigne1Etablissement' => '',
            'caractereEmployeurEtablissement' => 'N',
        ];
    }

    /**
     * Dossier de stockage temporaire de l'application de test, à supprimer en fin de test par
     * `File::deleteDirectory()`.
     */
    public static function stockageTemporaire(Application $app): string
    {
        $chemin = sys_get_temp_dir().'/cimeo-sirene-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists($chemin);
        $app->useStoragePath($chemin);

        return $chemin;
    }

    /**
     * Répond au jeu SIRENE de novembre 2026 et sert les deux archives données.
     *
     * @param  string|MockResponse  $unites  octets du zip des unités légales, ou réponse à servir
     * @param  string|MockResponse  $etablissements  octets du zip des établissements, ou réponse à servir
     */
    public static function servir(string|MockResponse $unites, string|MockResponse $etablissements): MockClient
    {
        $servir = fn (string|MockResponse $fichier): MockResponse => $fichier instanceof MockResponse
            ? $fichier
            : MockResponse::make($fichier, 200, ['Content-Type' => 'application/zip']);

        return MockClient::global([
            LireJeuSirene::class => MockResponse::make(DataGouvPayload::jeuSirene()),
            TelechargerFichier::class => fn (PendingRequest $requete): MockResponse => $requete->getUrl() === DataGouvPayload::UNITES_LEGALES
                ? $servir($unites)
                : $servir($etablissements),
        ]);
    }

    /**
     * Sert les deux archives et lance le chargement du stock ; rend le code de sortie de la tâche.
     *
     * @param  non-empty-list<array<string, string>>  $unites
     * @param  non-empty-list<array<string, string>>  $etablissements
     * @param  list<string>  $colonnesRetirees  colonnes absentes du fichier des unités
     */
    public static function charger(array $unites, array $etablissements, array $colonnesRetirees = []): int
    {
        self::servir(self::zip($unites, $colonnesRetirees), self::zip($etablissements));

        return Artisan::call('identite:charger-stock-sirene');
    }

    /**
     * Octets de l'archive : un CSV dont l'en-tête est celui de la première ligne.
     *
     * @param  non-empty-list<array<string, string>>  $lignes
     * @param  list<string>  $retirees  colonnes à retirer de l'en-tête et des lignes
     * @param  non-empty-list<string>  $nomsCsv  le même CSV sous chacun de ces noms
     */
    public static function zip(array $lignes, array $retirees = [], array $nomsCsv = ['Stock.csv']): string
    {
        return self::zipBrut(self::csv($lignes, $retirees), $nomsCsv);
    }

    /**
     * Texte CSV : en-tête de la première ligne, puis chaque ligne.
     *
     * @param  non-empty-list<array<string, string>>  $lignes
     * @param  list<string>  $retirees  colonnes à retirer de l'en-tête et des lignes
     */
    public static function csv(array $lignes, array $retirees = []): string
    {
        $entete = array_values(array_diff(array_keys($lignes[0]), $retirees));
        $csv = fopen('php://temp', 'w+');
        fputcsv($csv, $entete, escape: '');

        foreach ($lignes as $ligne) {
            fputcsv($csv, array_map(fn (string $colonne): string => $ligne[$colonne] ?? '', $entete), escape: '');
        }

        rewind($csv);
        $texte = (string) stream_get_contents($csv);
        fclose($csv);

        return $texte;
    }

    /**
     * Octets d'une archive qui porte le texte donné.
     *
     * @param  non-empty-list<string>  $nomsCsv  le même texte sous chacun de ces noms
     */
    public static function zipBrut(string $contenu, array $nomsCsv = ['Stock.csv']): string
    {
        $chemin = tempnam(sys_get_temp_dir(), 'cimeo-zip-');
        $archive = new ZipArchive;

        if ($archive->open($chemin, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Archive d'essai impossible à créer : {$chemin}");
        }

        foreach ($nomsCsv as $nom) {
            $archive->addFromString($nom, $contenu);
        }

        $archive->close();

        $octets = (string) file_get_contents($chemin);
        unlink($chemin);

        return $octets;
    }
}
