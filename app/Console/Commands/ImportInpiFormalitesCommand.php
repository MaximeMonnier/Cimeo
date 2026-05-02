<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use ZipArchive;

/**
 * Importe les représentants depuis le stock RNE formalités (INPI Open Data).
 *
 * Source  : FTP INPI → stock_RNE_formalites_NIVEAU1_*.zip (~15 GB compressé, ~117 GB décompressé)
 * Cibles  :
 *   - bodacc_scan : nom_dirigeant, fonction_dirigeant, date_naissance_dirigeant,
 *                   capital_social, forme_juridique_inpi, nb_etablissements, nb_representants
 *   - companies   : capital, forme_juridique_inpi, nb_etablissements, nb_representants
 *   - company_officers : upsert du dirigeant principal (name, role, birth_date)
 *
 * Chaque fichier JSON du ZIP est chargé via getFromIndex() + json_decode.
 * Fichiers ≥ 80 Mo : ignorés (log warning) — extractTo() bloque PHP sur ce type de ZIP.
 */
class ImportInpiFormalitesCommand extends Command
{
    protected $signature = 'inpi:import-formalites
                            {--zip=        : Chemin ZIP (défaut: storage/app/inpi_formalites/stock_RNE_formalites_*.zip)}
                            {--sample=0    : Afficher N entrées brutes sans écriture (inspecter la structure JSON)}
                            {--limit=      : Nombre maximum d\'entrées à traiter}
                            {--force       : Écraser les valeurs non-null existantes}
                            {--dry-run     : Simulation sans écriture en base}
                            {--only-bodacc : Mettre à jour uniquement bodacc_scan}
                            {--only-companies : Mettre à jour uniquement companies + company_officers}
                            {--skip-indices= : Indices ZIP à ignorer (ex: 131,250,400)}';

    protected $description = 'Importe dirigeants/capital depuis le stock RNE formalités (ZIP streamé, sans extraction)';

    private const BATCH_SIZE    = 500;
    private const PROGRESS_FILE = 'inpi_formalites_progress.txt';

    public function handle(): int
    {
        set_time_limit(0);
        ini_set('memory_limit', '2G');

        $zipPath       = $this->resolveZipPath();
        $sampleCount   = (int) $this->option('sample');
        $limit         = $this->option('limit') ? (int) $this->option('limit') : null;
        $force         = (bool) $this->option('force');
        $dryRun        = (bool) $this->option('dry-run');
        $onlyBodacc    = (bool) $this->option('only-bodacc');
        $onlyCompanies = (bool) $this->option('only-companies');
        $skipIndices   = $this->option('skip-indices')
            ? array_flip(array_map('intval', explode(',', $this->option('skip-indices'))))
            : [];

        if (! $zipPath) {
            $this->error('Aucun fichier ZIP trouvé. Copiez stock_RNE_formalites_*.zip dans storage/app/inpi_formalites/');
            $this->line('Ou précisez --zip=/chemin/vers/fichier.zip');
            return self::FAILURE;
        }

        $this->info("ZIP : {$zipPath}");
        $this->info('Ouverture du ZIP (lecture seule, aucune extraction)...');

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::RDONLY) !== true) {
            $this->error("Impossible d'ouvrir : {$zipPath}");
            return self::FAILURE;
        }

        $numFiles = $zip->numFiles;
        $this->info("{$numFiles} fichier(s) dans le ZIP.");

        // ── Mode inspection ───────────────────────────────────────────────────
        if ($sampleCount > 0) {
            return $this->runSample($zip, $sampleCount);
        }

        // ── Chargement SIRENs connus ──────────────────────────────────────────
        $this->info('Chargement des SIRENs depuis companies...');
        $companySirenMap = DB::table('companies')
            ->whereNotNull('siren')->where('siren', '!=', '')
            ->whereNull('deleted_at')
            ->pluck('id', 'siren')
            ->all(); // [ siren => company_id ]
        $this->info(number_format(count($companySirenMap)) . ' SIRENs entreprises.');

        $this->info('Chargement des SIRENs depuis bodacc_scan...');
        $bodaccSirens = DB::table('bodacc_scan')
            ->whereNotNull('siren')->where('siren', '!=', '')
            ->distinct()->pluck('siren')
            ->flip()->all(); // set: siren → true
        $this->info(number_format(count($bodaccSirens)) . ' SIRENs bodacc_scan.');

        // ── Progression ───────────────────────────────────────────────────────
        $progressPath  = storage_path('app/' . self::PROGRESS_FILE);
        $lastProcessed = file_exists($progressPath) ? (int) trim(file_get_contents($progressPath)) : -1;
        if ($lastProcessed >= 0) {
            $resumeIdx = $lastProcessed + 1;
            $this->line("Reprise depuis l'entrée ZIP #{$resumeIdx}.");
        }

        // ── Traitement ────────────────────────────────────────────────────────
        $stats = [
            'entries_read'    => 0,
            'matched'         => 0,
            'bodacc_updated'  => 0,
            'company_updated' => 0,
            'officer_upserted'=> 0,
            'skipped'         => 0,
            'large_skipped'   => 0,
            'errors'          => 0,
        ];

        // Batches : siren → data (bodacc) | company_id → data (companies)
        $bodaccBatch   = [];
        $companyBatch  = [];
        $officerBatch  = [];

        $debugLogPath = '/tmp/inpi_debug.log';
        $this->dlog($debugLogPath, "=== DÉMARRAGE (resume depuis #{$lastProcessed}) ===");

        $bar = $this->output->createProgressBar($numFiles);
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% | %message%');
        $bar->setMessage('Démarrage...');
        $bar->start();

        for ($fileIdx = 0; $fileIdx < $numFiles; $fileIdx++) {
            $name = $zip->getNameIndex($fileIdx);

            if (! str_ends_with(strtolower($name), '.json')) {
                $bar->advance();
                continue;
            }

            if ($fileIdx <= $lastProcessed) {
                $bar->advance();
                continue;
            }

            if (isset($skipIndices[$fileIdx])) {
                $this->line("\n  <comment>Index {$fileIdx} ({$name}) ignoré via --skip-indices.</comment>");
                if (! $dryRun) {
                    file_put_contents($progressPath, $fileIdx);
                }
                $bar->advance();
                continue;
            }

            $bar->setMessage(basename($name));
            $mem = round(memory_get_usage(true) / 1024 / 1024);
            $this->dlog($debugLogPath, "[#{$fileIdx}] START {$name} | mem={$mem}Mo");

            try {
                // statIndex() peut retourner false si l'index est invalide
                $stat             = $zip->statIndex($fileIdx);
                $uncompressedSize = is_array($stat) ? ($stat['size'] ?? 0) : 0;
                $compressedSize   = is_array($stat) ? ($stat['comp_size'] ?? 0) : 0;
                $sizeMB           = round($uncompressedSize / 1024 / 1024, 1);

                // Fichiers ≥ 80 Mo (ou compressé ≥ 20 Mo) : ignorés.
                $isTooLarge = ($uncompressedSize >= 80 * 1024 * 1024)
                    || ($uncompressedSize === 0 && $compressedSize >= 20 * 1024 * 1024);

                if ($isTooLarge) {
                    $this->dlog($debugLogPath, "[#{$fileIdx}] SKIP too_large {$sizeMB}Mo");
                    Log::warning("inpi:import-formalites : fichier trop volumineux ignoré", [
                        'file' => $name, 'size' => "{$sizeMB}Mo",
                    ]);
                    $stats['large_skipped']++;
                    if (! $dryRun) {
                        file_put_contents($progressPath, $fileIdx);
                    }
                    $bar->advance();
                    continue;
                }

                $t0 = microtime(true);
                $this->dlog($debugLogPath, "[#{$fileIdx}] READ_START {$sizeMB}Mo");
                $content = $this->readFileFromZip($zipPath, $name);
                $elapsed = round(microtime(true) - $t0, 2);

                if ($content === false) {
                    $this->dlog($debugLogPath, "[#{$fileIdx}] READ_FAIL timeout/erreur après {$elapsed}s");
                    $stats['errors']++;
                    Log::warning('inpi:import-formalites : lecture impossible (timeout ou erreur unzip)', [
                        'file' => $name, 'index' => $fileIdx,
                    ]);
                    if (! $dryRun) {
                        file_put_contents($progressPath, $fileIdx);
                    }
                    $bar->advance();
                    continue;
                }

                $this->dlog($debugLogPath, "[#{$fileIdx}] READ_OK {$elapsed}s (" . strlen($content) . " octets)");

                $t1 = microtime(true);
                $this->dlog($debugLogPath, "[#{$fileIdx}] JSON_DECODE_START");
                $decoded = json_decode($content, true);
                unset($content);
                $elapsed = round(microtime(true) - $t1, 2);

                if (! is_array($decoded)) {
                    $this->dlog($debugLogPath, "[#{$fileIdx}] JSON_DECODE_FAIL ({$elapsed}s)");
                    $stats['errors']++;
                    if (! $dryRun) {
                        file_put_contents($progressPath, $fileIdx);
                    }
                    $bar->advance();
                    continue;
                }

                $nbEntries = count($decoded);
                $this->dlog($debugLogPath, "[#{$fileIdx}] JSON_DECODE_OK {$elapsed}s | {$nbEntries} entrées");

                $t2 = microtime(true);
                $this->dlog($debugLogPath, "[#{$fileIdx}] PROCESS_START");
                $fileStats = $this->processContentArray(
                    entries        : $decoded,
                    companySirenMap: $companySirenMap,
                    bodaccSirens   : $bodaccSirens,
                    bodaccBatch    : $bodaccBatch,
                    companyBatch   : $companyBatch,
                    officerBatch   : $officerBatch,
                    onlyBodacc     : $onlyBodacc,
                    onlyCompanies  : $onlyCompanies,
                    limit          : $limit,
                    totalRead      : $stats['entries_read'],
                );
                unset($decoded);
                $elapsed = round(microtime(true) - $t2, 2);
                $this->dlog($debugLogPath, "[#{$fileIdx}] PROCESS_OK {$elapsed}s | matched={$fileStats['matched']}");

                $stats['entries_read'] += $fileStats['read'];
                $stats['matched']      += $fileStats['matched'];
                $stats['skipped']      += $fileStats['skipped'];
                $stats['errors']       += $fileStats['errors'];

                // Flush si batch plein — reset systématique même en cas d'erreur
                if (count($bodaccBatch) >= self::BATCH_SIZE) {
                    $this->dlog($debugLogPath, "[#{$fileIdx}] FLUSH_BODACC_START (" . count($bodaccBatch) . ")");
                    try {
                        $stats['bodacc_updated'] += $this->flushBodacc($bodaccBatch, $dryRun);
                        $this->dlog($debugLogPath, "[#{$fileIdx}] FLUSH_BODACC_OK");
                    } catch (\Throwable $e) {
                        $this->dlog($debugLogPath, "[#{$fileIdx}] FLUSH_BODACC_ERROR " . $e->getMessage());
                        Log::error('inpi:import-formalites flush bodacc', ['error' => $e->getMessage()]);
                    }
                    $bodaccBatch = [];
                }
                if (count($companyBatch) >= self::BATCH_SIZE) {
                    $this->dlog($debugLogPath, "[#{$fileIdx}] FLUSH_COMPANIES_START (" . count($companyBatch) . ")");
                    try {
                        $stats['company_updated'] += $this->flushCompanies($companyBatch, $dryRun);
                        $this->dlog($debugLogPath, "[#{$fileIdx}] FLUSH_COMPANIES_OK");
                    } catch (\Throwable $e) {
                        $this->dlog($debugLogPath, "[#{$fileIdx}] FLUSH_COMPANIES_ERROR " . $e->getMessage());
                    }
                    $companyBatch = [];
                }
                if (count($officerBatch) >= self::BATCH_SIZE) {
                    $this->dlog($debugLogPath, "[#{$fileIdx}] FLUSH_OFFICERS_START (" . count($officerBatch) . ")");
                    try {
                        $stats['officer_upserted'] += $this->flushOfficers($officerBatch, $dryRun);
                        $this->dlog($debugLogPath, "[#{$fileIdx}] FLUSH_OFFICERS_OK");
                    } catch (\Throwable $e) {
                        $this->dlog($debugLogPath, "[#{$fileIdx}] FLUSH_OFFICERS_ERROR " . $e->getMessage());
                    }
                    $officerBatch = [];
                }

                if (! $dryRun) {
                    file_put_contents($progressPath, $fileIdx);
                }
                $this->dlog($debugLogPath, "[#{$fileIdx}] DONE");

                if ($limit !== null && $stats['entries_read'] >= $limit) {
                    $this->newLine();
                    $this->warn("Limite de {$limit} entrées atteinte.");
                    break;
                }

            } catch (\Throwable $e) {
                $stats['errors']++;
                Log::error('inpi:import-formalites : erreur fichier ZIP', [
                    'file'  => $name,
                    'error' => $e->getMessage(),
                ]);
                // Marquer comme traité même en cas d'erreur fatale (OOM…)
                // pour éviter une boucle infinie sur le même fichier à la prochaine reprise.
                if (! $dryRun) {
                    file_put_contents($progressPath, $fileIdx);
                }
            }

            $bar->advance();
            DB::reconnect();
        }

        // Flush final
        $stats['bodacc_updated']   += $this->flushBodacc($bodaccBatch, $dryRun);
        $stats['company_updated']  += $this->flushCompanies($companyBatch, $dryRun);
        $stats['officer_upserted'] += $this->flushOfficers($officerBatch, $dryRun);

        $zip->close();

        $bar->setMessage('Terminé');
        $bar->finish();
        $this->newLine(2);

        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['Entrées JSON lues',            number_format($stats['entries_read'])],
                ['Correspondances (SIREN)',       number_format($stats['matched'])],
                ['bodacc_scan mis à jour (lignes)', "<fg=green>" . number_format($stats['bodacc_updated']) . "</>"],
                ['companies mis à jour',          "<fg=green>" . number_format($stats['company_updated']) . "</>"],
                ['company_officers upsertés',     "<fg=green>" . number_format($stats['officer_upserted']) . "</>"],
                ['Ignorés (déjà remplis)',         number_format($stats['skipped'])],
                ['Fichiers trop volumineux (ignorés)', $stats['large_skipped'] > 0 ? "<fg=yellow>{$stats['large_skipped']}</>" : '0'],
                ['Erreurs',                        $stats['errors'] > 0 ? "<fg=red>{$stats['errors']}</>" : '0'],
            ]
        );

        if (! $dryRun) {
            file_put_contents($progressPath, -1);
        }

        return self::SUCCESS;
    }

    // =========================================================================
    // Streaming
    // =========================================================================

    private function processContentArray(
        array $entries,
        array $companySirenMap,
        array $bodaccSirens,
        array &$bodaccBatch,
        array &$companyBatch,
        array &$officerBatch,
        bool $onlyBodacc,
        bool $onlyCompanies,
        ?int $limit,
        int $totalRead,
    ): array {
        $stats = ['read' => 0, 'matched' => 0, 'skipped' => 0, 'errors' => 0];

        foreach ($entries as $entry) {
            if ($limit !== null && ($totalRead + $stats['read']) >= $limit) {
                break;
            }

            if (! is_array($entry)) {
                continue;
            }

            $stats['read']++;
            $parsed = $this->parseEntry($entry);
            if ($parsed !== null) {
                $this->addToBatches(
                    $parsed, $companySirenMap, $bodaccSirens,
                    $bodaccBatch, $companyBatch, $officerBatch,
                    $onlyBodacc, $onlyCompanies, $stats
                );
            }
        }

        return $stats;
    }

    /**
     * Extrait les champs utiles d'une entrée RNE (formalités).
     *
     * Structure réelle observée dans stock_RNE_formalites_NIVEAU1_*.zip :
     *   entry.siren                                     → SIREN
     *   entry.formeJuridique                            → code forme juridique (string, ex: "5499")
     *   entry.nombreRepresentantsActifs                 → nb représentants
     *   entry.nombreEtablissementsOuverts               → nb établissements
     *   entry.formality.typePersonne                    → "P" (physique) ou "M" (morale)
     *   entry.formality.content.personnePhysique        → entrepreneur individuel
     *     .identite.entrepreneur.descriptionPersonne    → nom, prenoms, dateDeNaissance
     *   entry.formality.content.personneMorale          → société
     *     .identite.description.montantCapital          → capital social
     *     .composition.pouvoirs[]                       → liste des dirigeants
     *       [].individu.descriptionPersonne             → nom, prenoms, dateDeNaissance
     *       [].qualites[].libelle                       → fonction (Gérant, Président…)
     */
    private function parseEntry(array $entry): ?array
    {
        $siren = $entry['siren'] ?? data_get($entry, 'formality.siren') ?? null;

        if (! $siren || strlen((string) $siren) !== 9) {
            return null;
        }

        $content     = $entry['formality']['content'] ?? [];
        $typePersonne = $entry['formality']['typePersonne'] ?? null;

        // ── Forme juridique (string à la racine) ──────────────────────────────
        $formeJuridique = $entry['formeJuridique']
            ?? data_get($content, 'natureCreation.formeJuridique')
            ?? null;

        // ── Compteurs (à la racine) ───────────────────────────────────────────
        $nbRepresentants  = isset($entry['nombreRepresentantsActifs'])
            ? (int) $entry['nombreRepresentantsActifs']
            : null;
        $nbEtablissements = isset($entry['nombreEtablissementsOuverts'])
            ? (int) $entry['nombreEtablissementsOuverts']
            : null;

        // ── Dirigeant + capital selon le type de personne ─────────────────────
        $nomDirigeant      = null;
        $fonctionDirigeant = null;
        $dateNaissance     = null;
        $capital           = null;

        if ($typePersonne === 'P' || isset($content['personnePhysique'])) {
            // Entrepreneur individuel
            $desc = data_get($content, 'personnePhysique.identite.entrepreneur.descriptionPersonne');
            if ($desc) {
                $nom     = $desc['nom'] ?? null;
                $prenoms = $desc['prenoms'] ?? null;
                if (is_array($prenoms)) {
                    $prenoms = implode(' ', $prenoms);
                }
                if ($nom) {
                    $nomDirigeant      = trim(($prenoms ? $prenoms . ' ' : '') . $nom);
                    $dateNaissance     = $desc['dateDeNaissance'] ?? null;
                    $fonctionDirigeant = 'Entrepreneur individuel';
                }
            }
        } elseif ($typePersonne === 'M' || isset($content['personneMorale'])) {
            // Société — capital
            $capital = data_get($content, 'personneMorale.identite.description.montantCapital')
                ?? data_get($content, 'personneMorale.capital.montant')
                ?? null;
            if ($capital === 0) {
                $capital = null;
            }

            // Dirigeants (pouvoirs)
            $pouvoirs = data_get($content, 'personneMorale.composition.pouvoirs', []);
            foreach ((array) $pouvoirs as $pouvoir) {
                $desc = data_get($pouvoir, 'individu.descriptionPersonne');
                if (! $desc) {
                    continue;
                }

                $nom     = $desc['nom'] ?? $desc['nomUsage'] ?? null;
                $prenoms = $desc['prenoms'] ?? $desc['prenom'] ?? null;
                if (is_array($prenoms)) {
                    $prenoms = implode(' ', $prenoms);
                }

                if (! $nom) {
                    continue;
                }

                $nomDirigeant  = trim(($prenoms ? $prenoms . ' ' : '') . $nom);
                $dateNaissance = $desc['dateDeNaissance'] ?? null;

                $qualites = $pouvoir['qualites'] ?? $pouvoir['roles'] ?? [];
                if (is_array($qualites) && ! empty($qualites)) {
                    $fonctionDirigeant = $qualites[0]['libelle'] ?? null;
                }
                $fonctionDirigeant ??= $pouvoir['roleEntreprise'] ?? null;

                break; // Premier dirigeant physique uniquement
            }
        }

        // Ignorer si aucune donnée exploitable
        if (! $nomDirigeant && ! $capital && ! $formeJuridique && $nbRepresentants === null) {
            return null;
        }

        return [
            'siren'                    => (string) $siren,
            'nom_dirigeant'            => $nomDirigeant,
            'fonction_dirigeant'       => $fonctionDirigeant ? mb_substr($fonctionDirigeant, 0, 100) : null,
            'date_naissance_dirigeant' => $dateNaissance ? mb_substr($dateNaissance, 0, 10) : null,
            'capital'                  => $capital !== null ? (int) $capital : null,
            'forme_juridique_inpi'     => $formeJuridique ? mb_substr((string) $formeJuridique, 0, 10) : null,
            'nb_etablissements'        => $nbEtablissements !== null ? min(255, $nbEtablissements) : null,
            'nb_representants'         => $nbRepresentants !== null ? min(255, $nbRepresentants) : null,
        ];
    }

    private function addToBatches(
        array $parsed,
        array $companySirenMap,
        array $bodaccSirens,
        array &$bodaccBatch,
        array &$companyBatch,
        array &$officerBatch,
        bool $onlyBodacc,
        bool $onlyCompanies,
        array &$stats,
    ): void {
        $siren     = $parsed['siren'];
        $inBodacc  = isset($bodaccSirens[$siren]);
        $companyId = $companySirenMap[$siren] ?? null;

        if (! $inBodacc && ! $companyId) {
            return;
        }

        $stats['matched']++;

        if ($inBodacc && ! $onlyCompanies) {
            $bodaccBatch[$siren] = $parsed;
        }

        if ($companyId && ! $onlyBodacc) {
            $companyBatch[$companyId] = $parsed;

            if ($parsed['nom_dirigeant']) {
                $officerBatch[] = [
                    'company_id' => $companyId,
                    'name'       => $parsed['nom_dirigeant'],
                    'role'       => $parsed['fonction_dirigeant'] ?? 'Dirigeant',
                    'birth_date' => $parsed['date_naissance_dirigeant'],
                    'is_active'  => true,
                    'source'     => 'inpi_formalites',
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }
    }

    // =========================================================================
    // Flush — bodacc_scan
    // =========================================================================

    private function flushBodacc(array $batch, bool $dryRun): int
    {
        if (empty($batch)) {
            return 0;
        }
        if ($dryRun) {
            return count($batch);
        }

        $force = (bool) $this->option('force');

        // Table temporaire + 1 seul UPDATE JOIN = N requêtes → 4 requêtes.
        DB::statement('CREATE TEMPORARY TABLE IF NOT EXISTS _inpi_tmp (
            siren                    VARCHAR(9)   NOT NULL COLLATE utf8mb4_unicode_ci,
            nom_dirigeant            VARCHAR(255) NULL     COLLATE utf8mb4_unicode_ci,
            fonction_dirigeant       VARCHAR(100) NULL     COLLATE utf8mb4_unicode_ci,
            date_naissance_dirigeant VARCHAR(10)  NULL     COLLATE utf8mb4_unicode_ci,
            capital_social           INT          NULL,
            forme_juridique_inpi     VARCHAR(10)  NULL     COLLATE utf8mb4_unicode_ci,
            nb_etablissements        TINYINT UNSIGNED NULL,
            nb_representants         TINYINT UNSIGNED NULL,
            PRIMARY KEY (siren)
        ) ENGINE=MEMORY DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

        DB::statement('DELETE FROM _inpi_tmp');

        // INSERT par chunks de 200 pour rester sous max_allowed_packet
        foreach (array_chunk(array_keys($batch), 200) as $sirenChunk) {
            $placeholders = implode(',', array_fill(0, count($sirenChunk), '(?,?,?,?,?,?,?,?)'));
            $params = [];
            foreach ($sirenChunk as $siren) {
                $data = $batch[$siren];
                array_push($params,
                    $siren,
                    $data['nom_dirigeant'],
                    $data['fonction_dirigeant'],
                    $data['date_naissance_dirigeant'],
                    $data['capital'],
                    $data['forme_juridique_inpi'],
                    $data['nb_etablissements'],
                    $data['nb_representants'],
                );
            }
            DB::statement("INSERT INTO _inpi_tmp VALUES {$placeholders}", $params);
        }

        if ($force) {
            $updated = DB::affectingStatement('
                UPDATE bodacc_scan b JOIN _inpi_tmp t ON b.siren = t.siren SET
                    b.nom_dirigeant            = COALESCE(t.nom_dirigeant,            b.nom_dirigeant),
                    b.fonction_dirigeant       = COALESCE(t.fonction_dirigeant,       b.fonction_dirigeant),
                    b.date_naissance_dirigeant = COALESCE(t.date_naissance_dirigeant, b.date_naissance_dirigeant),
                    b.capital_social           = COALESCE(t.capital_social,           b.capital_social),
                    b.forme_juridique_inpi     = COALESCE(t.forme_juridique_inpi,     b.forme_juridique_inpi),
                    b.nb_etablissements        = COALESCE(t.nb_etablissements,        b.nb_etablissements),
                    b.nb_representants         = COALESCE(t.nb_representants,         b.nb_representants)
            ');
        } else {
            $updated = DB::affectingStatement('
                UPDATE bodacc_scan b JOIN _inpi_tmp t ON b.siren = t.siren SET
                    b.nom_dirigeant            = IF(b.nom_dirigeant            IS NULL, t.nom_dirigeant,            b.nom_dirigeant),
                    b.fonction_dirigeant       = IF(b.fonction_dirigeant       IS NULL, t.fonction_dirigeant,       b.fonction_dirigeant),
                    b.date_naissance_dirigeant = IF(b.date_naissance_dirigeant IS NULL, t.date_naissance_dirigeant, b.date_naissance_dirigeant),
                    b.capital_social           = IF(b.capital_social           IS NULL, t.capital_social,           b.capital_social),
                    b.forme_juridique_inpi     = IF(b.forme_juridique_inpi     IS NULL, t.forme_juridique_inpi,     b.forme_juridique_inpi),
                    b.nb_etablissements        = IF(b.nb_etablissements        IS NULL, t.nb_etablissements,        b.nb_etablissements),
                    b.nb_representants         = IF(b.nb_representants         IS NULL, t.nb_representants,         b.nb_representants)
            ');
        }

        return $updated;
    }

    // =========================================================================
    // Flush — companies
    // =========================================================================

    private function flushCompanies(array $batch, bool $dryRun): int
    {
        if (empty($batch)) {
            return 0;
        }
        if ($dryRun) {
            return count($batch);
        }

        $updated = 0;
        $force   = (bool) $this->option('force');

        foreach (array_chunk(array_keys($batch), 100) as $idChunk) {
            $existing = DB::table('companies')
                ->whereIn('id', $idChunk)
                ->select(['id', 'capital', 'forme_juridique_inpi', 'nb_etablissements', 'nb_representants'])
                ->get()
                ->keyBy('id');

            foreach ($idChunk as $companyId) {
                $data = $batch[$companyId];
                $row  = $existing->get($companyId);
                if (! $row) {
                    continue;
                }

                $update = [];
                $mapping = [
                    'capital'              => $data['capital'],
                    'forme_juridique_inpi' => $data['forme_juridique_inpi'],
                    'nb_etablissements'    => $data['nb_etablissements'],
                    'nb_representants'     => $data['nb_representants'],
                ];

                foreach ($mapping as $col => $val) {
                    if ($val === null) {
                        continue;
                    }
                    if (! isset($row->$col) || $row->$col === null || $force) {
                        $update[$col] = $val;
                    }
                }

                if (! empty($update)) {
                    DB::table('companies')->where('id', $companyId)->update($update);
                    $updated++;
                }
            }
        }

        return $updated;
    }

    // =========================================================================
    // Flush — company_officers
    // =========================================================================

    private function flushOfficers(array $batch, bool $dryRun): int
    {
        if (empty($batch)) {
            return 0;
        }
        if ($dryRun) {
            return count($batch);
        }

        // Ne pas dupliquer si un officer source=inpi_formalites existe déjà pour ce company_id
        $existingIds = DB::table('company_officers')
            ->where('source', 'inpi_formalites')
            ->whereIn('company_id', array_column($batch, 'company_id'))
            ->pluck('company_id')
            ->flip()
            ->all();

        $toInsert = array_filter($batch, fn($r) => ! isset($existingIds[$r['company_id']]));

        // Normalise birth_date : INPI fournit "YYYY-MM", MySQL DATE attend "YYYY-MM-DD"
        // Valeurs invalides ("?", null, vide) → NULL
        $toInsert = array_map(function (array $r): array {
            $d = $r['birth_date'] ?? null;
            if ($d && preg_match('/^\d{4}-\d{2}$/', $d)) {
                $r['birth_date'] = $d . '-01';
            } elseif (! $d || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
                $r['birth_date'] = null;
            }
            return $r;
        }, $toInsert);

        if (! empty($toInsert)) {
            DB::table('company_officers')->insert(array_values($toInsert));
        }

        return count($toInsert);
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    private function runSample(ZipArchive $zip, int $count): int
    {
        $this->info("Mode inspection : {$count} première(s) entrée(s).");

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (! str_ends_with(strtolower($name), '.json')) {
                continue;
            }

            $this->line("Fichier : {$name}");
            $stream    = $zip->getStream($name);
            $firstChar = fgetc($stream);
            $isArray   = ($firstChar === '[');
            $this->line('Format : ' . ($isArray ? 'JSON array []' : 'NDJSON / multiline'));

            $shown = 0;
            if ($isArray) {
                $raw     = $firstChar . stream_get_contents($stream);
                $entries = json_decode($raw, true) ?? [];
                unset($raw);
                foreach (array_slice($entries, 0, $count) as $idx => $entry) {
                    $this->line("\n--- Entrée #{$idx} ---");
                    $this->line(json_encode($entry, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                    $shown++;
                }
            } else {
                $line = $firstChar . fgets($stream);
                while ($shown < $count && ! feof($stream)) {
                    $clean = rtrim(trim($line), ',');
                    if ($clean !== '' && $clean !== '[' && $clean !== ']') {
                        $entry = json_decode($clean, true);
                        if ($entry) {
                            $this->line("\n--- Entrée #{$shown} ---");
                            $this->line(json_encode($entry, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                            $shown++;
                        }
                    }
                    $line = fgets($stream);
                }
            }

            fclose($stream);
            break; // Un seul fichier suffit pour l'inspection
        }

        $zip->close();
        return self::SUCCESS;
    }

    private function dlog(string $path, string $message): void
    {
        file_put_contents($path, date('H:i:s') . ' ' . $message . PHP_EOL, FILE_APPEND);
    }

    /**
     * Lit une entrée du ZIP via `timeout unzip -p` pour éviter que getFromIndex()
     * bloque indéfiniment sur des entrées corrompues ou mal compressées.
     * Retourne false si le fichier ne peut pas être lu ou si le timeout est atteint.
     */
    private function readFileFromZip(string $zipPath, string $name, int $maxSeconds = 45): string|false
    {
        $cmd = sprintf(
            'timeout %d unzip -p %s %s 2>/dev/null',
            $maxSeconds,
            escapeshellarg($zipPath),
            escapeshellarg($name),
        );

        // stdin explicitement fermé (/dev/null) — évite que unzip attende une saisie
        // interactive sur le terminal quand il rencontre une entrée ZIP problématique.
        $process = proc_open($cmd, [
            0 => ['file', '/dev/null', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes);

        if (! is_resource($process)) {
            return false;
        }

        $content  = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        // timeout retourne 124 si le process a été tué ; unzip retourne 0 en succès
        if ($exitCode !== 0 || $content === '' || $content === false) {
            return false;
        }

        return $content;
    }

    private function resolveZipPath(): ?string
    {
        $explicit = $this->option('zip');
        if ($explicit) {
            return file_exists($explicit) ? $explicit : null;
        }

        $dir   = storage_path('app/inpi_formalites');
        $files = glob($dir . '/stock_RNE_formalites*.zip');

        if (empty($files)) {
            return null;
        }

        usort($files, fn($a, $b) => filemtime($b) <=> filemtime($a));
        return $files[0];
    }
}
