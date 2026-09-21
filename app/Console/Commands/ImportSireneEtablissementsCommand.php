<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\StreamsZippedCsv;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Module « Entreprises actives » — passe 1/2 : adresses des sièges.
 *
 * Lit le fichier stock SIRENE `StockEtablissement` (INSEE, ~2,9 Go zippé, ~40 M de
 * lignes) et n'en retient que les SIÈGES (un seul par SIREN), dans la table de
 * staging `sirene_sieges`.
 *
 * ⚠️ Le siège est retenu QUEL QUE SOIT son état administratif. C'est l'état de
 *    l'unité légale qui décide qu'une entreprise est active, et il est filtré dans
 *    la passe 2. Filtrer ici sur l'état de l'ÉTABLISSEMENT privait 943 876 entreprises
 *    actives (21,9 %) de leur adresse — donc du filtre géographique.
 *
 * ⚠️ ORDRE OBLIGATOIRE : cette commande doit tourner AVANT
 *    `sirene:import-unites-legales`, qui vient y chercher l'adresse par SIREN.
 *    Lancée après, elle ne servirait à rien — les entreprises seraient déjà
 *    insérées sans adresse, donc sans département, donc non filtrables.
 *
 * Le ZIP n'est JAMAIS extrait sur disque : il est streamé via `unzip -p`, comme
 * le fait `inpi:import-formalites` pour le stock RNE. stdin est explicitement
 * fermé — sans ça, `unzip` hérite du terminal de `docker exec -it` et attend
 * indéfiniment une saisie.
 */
class ImportSireneEtablissementsCommand extends Command
{
    use StreamsZippedCsv;

    protected $signature = 'sirene:import-etablissements
                            {--zip=      : Chemin du ZIP (défaut: storage/app/sirene/StockEtablissement*.zip)}
                            {--limit=    : Nombre maximum de sièges retenus (test)}
                            {--dry-run   : Compte sans rien écrire en base}
                            {--resume    : Reprend où le run précédent s\'est arrêté (ne vide pas la table)}';

    protected $description = 'Importe les adresses des sièges depuis le stock SIRENE StockEtablissement';

    private const BATCH_SIZE    = 2000;
    private const PROGRESS_FILE = 'sirene_etablissements_progress.txt';

    public function handle(): int
    {
        if (! $this->ensureUnzipAvailable()) {
            return self::FAILURE;
        }

        set_time_limit(0);
        ini_set('memory_limit', '1G');

        $zipPath = $this->resolveZipPath();
        if (! $zipPath) {
            $this->error('Aucun fichier trouvé. Placez StockEtablissement_utf8.zip dans storage/app/sirene/');
            $this->line('Ou précisez --zip=/chemin/vers/fichier.zip');
            $this->line('Source : https://www.data.gouv.fr/fr/datasets/base-sirene-des-entreprises-et-de-leurs-etablissements-siren-siret/');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $resume = (bool) $this->option('resume');
        $limit  = $this->option('limit') ? (int) $this->option('limit') : null;

        $progressPath = storage_path('app/' . self::PROGRESS_FILE);
        $skipLines    = $resume && file_exists($progressPath)
            ? (int) trim((string) file_get_contents($progressPath))
            : 0;

        if (! $dryRun && ! $resume) {
            $this->warn('Vidage de la table de staging sirene_sieges…');
            DB::table('sirene_sieges')->truncate();
        }
        if ($resume && $skipLines > 0) {
            $this->line("Reprise : {$skipLines} lignes déjà lues, elles seront sautées.");
        }

        $this->info("Fichier : {$zipPath}");
        $this->info('Lecture en streaming (le ZIP n\'est pas extrait sur disque)…');

        $handle = $this->openZipStream($zipPath);
        if (! $handle) {
            $this->error('Impossible d\'ouvrir le flux — la commande `unzip` est-elle disponible ?');

            return self::FAILURE;
        }

        $header = fgetcsv($handle['pipe']);
        if (! $header) {
            $this->error('Fichier vide ou illisible.');
            $this->closeZipStream($handle);

            return self::FAILURE;
        }
        $idx = array_flip($header);

        if (! $this->ensureColumns($idx, ['siren', 'nic', 'etablissementSiege', 'codeCommuneEtablissement'])) {
            $this->closeZipStream($handle);

            return self::FAILURE;
        }

        $read = 0;
        $kept = 0;
        $batch = [];

        while (($row = fgetcsv($handle['pipe'])) !== false) {
            $read++;

            if ($read <= $skipLines) {
                continue;
            }

            if ($read % 2_000_000 === 0) {
                $this->line(sprintf('  … %s lignes lues, %s sièges retenus', number_format($read), number_format($kept)));
            }

            // Seul le SIÈGE nous intéresse : un établissement secondaire ne définit pas
            // la localisation de l'entreprise. Le fichier n'en marque qu'un par SIREN.
            if (($row[$idx['etablissementSiege']] ?? '') !== 'true') {
                continue;
            }

            // ⚠️ NE PAS filtrer sur `etatAdministratifEtablissement`. C'est l'état de
            // l'UNITÉ LÉGALE qui détermine si l'entreprise est active, et il est déjà
            // filtré dans la passe 2. Un siège marqué fermé porte toujours la dernière
            // adresse connue — l'INSEE la publie d'ailleurs lui-même.
            // Mesuré en écartant les sièges fermés : **943 876 entreprises actives
            // (21,9 %) se retrouvaient sans département**, donc absentes du filtre
            // géographique. Vérifié sur la source : SIREN 005750187 → unité légale
            // active, siège fermé, adresse bien publiée (04 — MISON).

            $siren = trim((string) ($row[$idx['siren']] ?? ''));
            if (strlen($siren) !== 9) {
                continue;
            }

            $codeCommune = trim((string) ($row[$idx['codeCommuneEtablissement']] ?? ''));

            $batch[] = [
                'siren'        => $siren,
                'siret'        => $siren . str_pad(trim((string) ($row[$idx['nic']] ?? '')), 5, '0', STR_PAD_LEFT),
                'adresse'      => $this->buildAdresse($row, $idx),
                'code_postal'  => $this->col($row, $idx, 'codePostalEtablissement', 10),
                'ville'        => $this->col($row, $idx, 'libelleCommuneEtablissement', 120),
                'code_commune' => $codeCommune !== '' ? substr($codeCommune, 0, 5) : null,
                'departement'  => $this->departementFromCommune($codeCommune),
                'enseigne'     => $this->col($row, $idx, 'enseigne1Etablissement', 150),
            ];
            $kept++;

            if (count($batch) >= self::BATCH_SIZE) {
                if (! $dryRun) {
                    DB::table('sirene_sieges')->insertOrIgnore($batch);
                    file_put_contents($progressPath, $read);
                }
                $batch = [];
            }

            if ($limit !== null && $kept >= $limit) {
                break;
            }
        }

        if ($batch && ! $dryRun) {
            DB::table('sirene_sieges')->insertOrIgnore($batch);
            file_put_contents($progressPath, $read);
        }

        $this->closeZipStream($handle);

        $this->newLine();
        $this->table(
            ['Indicateur', 'Valeur'],
            [
                ['Lignes lues', number_format($read)],
                ['Sièges retenus', '<fg=green>' . number_format($kept) . '</>'],
                ['Mode', $dryRun ? '<fg=yellow>DRY-RUN (rien écrit)</>' : 'écriture effectuée'],
            ]
        );

        if (! $dryRun) {
            @unlink($progressPath);

            // ⚠️ OBLIGATOIRE — ne pas supprimer.
            // Après un chargement massif, InnoDB n'a aucune statistique à jour sur la table.
            // La passe 2 y fait une jointure (`LEFT JOIN sirene_sieges`) dont le plan dépend
            // directement de ces statistiques : sans ANALYZE, l'optimiseur travaille à
            // l'aveugle sur 15 M de lignes. Mesuré sur la version précédente de l'import :
            // une même requête passait de 246 s à 6 ms après ANALYZE.
            $this->line('Mise à jour des statistiques d\'index (indispensable à la passe 2)…');
            DB::statement('ANALYZE TABLE sirene_sieges');

            $this->info('Passe 1/2 terminée. Enchaînez avec : php artisan sirene:import-unites-legales');
        }

        return self::SUCCESS;
    }

    /** Adresse du siège recomposée depuis les composants SIRENE. */
    private function buildAdresse(array $row, array $idx): ?string
    {
        $parts = array_filter([
            $this->col($row, $idx, 'numeroVoieEtablissement', 10),
            $this->col($row, $idx, 'indiceRepetitionEtablissement', 10),
            $this->col($row, $idx, 'typeVoieEtablissement', 30),
            $this->col($row, $idx, 'libelleVoieEtablissement', 100),
        ]);

        $adresse = trim(implode(' ', $parts));

        return $adresse !== '' ? substr($adresse, 0, 200) : null;
    }

    /**
     * Code département depuis le CODE COMMUNE INSEE — plus fiable que le code postal.
     * Corse : 2A / 2B. Outre-mer : 3 caractères (971-978, 984-988).
     */
    private function departementFromCommune(string $codeCommune): ?string
    {
        $code = strtoupper(trim($codeCommune));
        if (strlen($code) < 2) {
            return null;
        }

        $prefix = substr($code, 0, 2);

        return ($prefix === '97' || $prefix === '98') ? substr($code, 0, 3) : $prefix;
    }

    private function resolveZipPath(): ?string
    {
        if ($explicit = $this->option('zip')) {
            return is_readable($explicit) ? $explicit : null;
        }

        $matches = glob(storage_path('app/sirene/StockEtablissement*.zip')) ?: [];

        return $matches[0] ?? null;
    }
}
