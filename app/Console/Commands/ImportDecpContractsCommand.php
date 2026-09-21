<?php

namespace App\Console\Commands;

use App\Models\Company;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ImportDecpContractsCommand extends Command
{
    protected $signature = 'decp:import
                            {--file= : Chemin vers un CSV local (sinon téléchargement auto)}
                            {--limit= : Nombre maximum de lignes à traiter}
                            {--dry-run : Simulation sans écriture en base}
                            {--force : Écraser les enregistrements existants (uid unique)}';

    protected $description = 'Importe les marchés publics DECP (data.gouv.fr) dans public_contracts';

    private const CSV_URL = 'https://www.data.gouv.fr/api/1/datasets/r/22847056-61df-452d-837d-8b8ceadbfc52';

    /** Longueur de `public_contracts.uid` — au-delà, l'identifiant est corrompu à la source. */
    private const UID_MAX_LENGTH = 100;

    // Mapping des noms de colonnes DECP (format varie selon l'année et la source)
    private const COL_ALIASES = [
        // Titulaire — toutes variantes connues
        'titulaires.id'          => 'titulaire_id',
        'titulaire.id'           => 'titulaire_id',
        'titulaireId'            => 'titulaire_id',
        'titulaire_id'           => 'titulaire_id',  // format consolidé underscore (format actuel)
        'titulaireid'            => 'titulaire_id',
        // Acheteur
        'acheteur.id'            => 'acheteur_id',
        'acheteurId'             => 'acheteur_id',
        'acheteur_id'            => 'acheteur_id',   // format consolidé underscore (format actuel)
        'acheteurid'             => 'acheteur_id',
        // Montant / durée
        'montant'                => 'montant',
        'dureeMois'              => 'duree_mois',
        'dureemois'              => 'duree_mois',
        'duree_mois'             => 'duree_mois',
        'dureemoisestimee'       => 'duree_mois',
        'dureeenmoisdumarcheouaccord' => 'duree_mois',
        // Date
        'dateNotification'       => 'date_notification',
        'datenotification'       => 'date_notification',
        'date_notification'      => 'date_notification',
        // Objet
        'objet'                  => 'objet',
        // UID
        'uid'                    => 'uid',
        'id'                     => 'uid',
        // Modification
        'modification'           => 'modification',
        'modificationId'         => 'modification',
        'modification_id'        => 'modification',
        'modificationidentifiant' => 'modification',
    ];

    public function handle(): int
    {
        set_time_limit(0);
        ini_set('memory_limit', '512M');

        $filePath = $this->option('file');
        $limit    = $this->option('limit') ? (int) $this->option('limit') : null;
        $dryRun   = (bool) $this->option('dry-run');
        $force    = (bool) $this->option('force');

        // Téléchargement si pas de fichier local
        if (! $filePath) {
            $filePath = $this->downloadCsv();
            if (! $filePath) {
                return self::FAILURE;
            }
            // Le CSV pèse ~2,5 Go et trois sorties le laissaient sur le disque : colonnes non
            // reconnues, `fopen` en échec, et toute exception de l'upsert. Un `finally` ne
            // couvrirait pas le dépassement mémoire, qui est justement le mode de panne observé.
            register_shutdown_function(static fn () => @unlink($filePath));
        }

        if (! file_exists($filePath)) {
            $this->error("Fichier introuvable : {$filePath}");
            return self::FAILURE;
        }

        // Chargement des SIRENs connus (HashMap O(1))
        $this->info('Chargement des SIRENs depuis companies...');
        $knownSirens = Company::whereNotNull('siren')
            ->where('siren', '!=', '')
            ->pluck('siren')
            ->flip()  // ['siren' => index] pour isset() rapide
            ->all();
        $this->info(number_format(count($knownSirens)) . ' SIRENs chargés.');

        // Parsing CSV en streaming
        $this->info("Import CSV" . ($dryRun ? ' [DRY-RUN]' : '') . " ...");

        $fh = fopen($filePath, 'r');
        if (! $fh) {
            $this->error("Impossible d'ouvrir : {$filePath}");
            return self::FAILURE;
        }

        // Détecter le séparateur (virgule ou point-virgule)
        $firstLine = fgets($fh);
        rewind($fh);
        $sep = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $headers  = null;
        $colMap   = [];
        $batch    = [];
        $stats    = ['read' => 0, 'matched' => 0, 'inserted' => 0, 'skipped' => 0, 'errors' => 0, 'uid_invalide' => 0];
        $bar      = null;

        while (($row = fgetcsv($fh, 0, $sep)) !== false) {
            // Première ligne = entêtes
            if ($headers === null) {
                $headers = array_map('trim', $row);
                $colMap  = $this->buildColMap($headers);
                if (empty($colMap)) {
                    $this->error('Colonnes DECP non reconnues. En-têtes détectés :');
                    $this->line(implode(', ', $headers));
                    $this->line('Colonnes mappées : ' . implode(', ', array_keys($colMap)));
                    fclose($fh);
                    return self::FAILURE;
                }
                $this->info('Colonnes mappées : ' . implode(', ', array_keys($colMap)));
                continue;
            }

            $stats['read']++;
            if ($limit !== null && $stats['read'] > $limit) {
                break;
            }

            // Lignes malformées (colonnes manquantes ou en trop) — skip silencieux
            if (count($row) !== count($headers)) {
                $stats['errors']++;
                continue;
            }
            $data = array_combine($headers, $row);

            // Extraire le SIREN depuis titulaire_id (SIREN 9 car. ou SIRET 14 car.)
            $titulaire = trim($data[$colMap['titulaire_id'] ?? ''] ?? '');
            $siren = $this->extractSiren($titulaire);
            if (! $siren || ! isset($knownSirens[$siren])) {
                continue;
            }

            $stats['matched']++;

            $uid = trim($data[$colMap['uid'] ?? ''] ?? '') ?: null;

            // La source publie une poignée d'identifiants corrompus : `1.7976931348623157`
            // (DBL_MAX) déroulé en entier, jusqu'à 332 caractères pour une colonne en 100.
            // Mesuré le 20/08/2026 : 20 lignes sur 3 240 022, la première à 83 % du fichier —
            // l'upsert levait donc, et les 17 % restants n'étaient jamais lus.
            if ($uid !== null && mb_strlen($uid) > self::UID_MAX_LENGTH) {
                $stats['uid_invalide']++;
                continue;
            }

            $montant          = $this->parseAmount($data[$colMap['montant'] ?? ''] ?? '');
            $dureeMois        = $this->parseInt($data[$colMap['duree_mois'] ?? ''] ?? '');
            $dateNotif        = $this->parseDate($data[$colMap['date_notification'] ?? ''] ?? '');
            $acheteurSiret    = $this->extractSiret($data[$colMap['acheteur_id'] ?? ''] ?? '');
            $modif            = max(0, (int) ($data[$colMap['modification'] ?? ''] ?? 0));
            $objet            = mb_substr(trim($data[$colMap['objet'] ?? ''] ?? ''), 0, 500);

            $dateFin = $this->computeDateFin($dateNotif, $dureeMois);

            $batch[] = [
                'siren'             => $siren,
                'uid'               => $uid,
                'montant'           => $montant,
                'duree_mois'        => $dureeMois,
                'date_notification' => $dateNotif,
                'date_fin_estimee'  => $dateFin,
                'objet'             => $objet ?: null,
                'acheteur_siret'    => $acheteurSiret,
                'modification_id'   => $modif,
                'created_at'        => now(),
                'updated_at'        => now(),
            ];

            if (count($batch) >= 500) {
                $inserted = $this->flush($batch, $force, $dryRun);
                $stats['inserted'] += $inserted;
                if (! $force) {
                    // Avec insertOrIgnore(), les lignes non insérées = conflits de contraintes uniques
                    // (uid et/ou autres index uniques éventuels).
                    $stats['skipped'] += count($batch) - $inserted;
                }
                $batch = [];
                DB::reconnect();

                if ($stats['read'] % 50000 === 0) {
                    $this->line("  {$stats['read']} lignes lues, {$stats['matched']} matchées, {$stats['inserted']} insérées...");
                }
            }
        }

        fclose($fh);

        if (! empty($batch)) {
            $inserted = $this->flush($batch, $force, $dryRun);
            $stats['inserted'] += $inserted;
            if (! $force) {
                // Même logique que ci-dessus : non-insérées = conflits de contraintes uniques.
                $stats['skipped'] += count($batch) - $inserted;
            }
        }

        $this->newLine();
        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['Lignes lues',               number_format($stats['read'])],
                ['Matchées (SIREN connu)',     number_format($stats['matched'])],
                ['Insérées / mises à jour',    '<fg=green>' . number_format($stats['inserted']) . '</>'],
                ['Ignorées (conflits uniques)', number_format($stats['skipped'])],
                ['Écartées (uid corrompu)',    $stats['uid_invalide'] > 0 ? '<fg=yellow>' . $stats['uid_invalide'] . '</>' : '0'],
                ['Erreurs',                    $stats['errors'] > 0 ? '<fg=red>' . $stats['errors'] . '</>' : '0'],
            ]
        );

        if (! $dryRun && $stats['inserted'] > 0) {
            $this->info('Import terminé. Lance maintenant : php artisan valuation:calculate --no-interaction');
        }

        return self::SUCCESS;
    }

    private function downloadCsv(): ?string
    {
        $dest = storage_path('app/decp_tmp.csv');
        $this->info('Téléchargement DECP CSV depuis data.gouv.fr (~2 Go) ...');
        $this->info('URL : ' . self::CSV_URL);

        $fh = fopen($dest, 'w');
        if (! $fh) {
            $this->error("Impossible de créer : {$dest}");
            return null;
        }

        $ch = curl_init(self::CSV_URL);
        curl_setopt_array($ch, [
            CURLOPT_FILE           => $fh,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => 3600,
            CURLOPT_CONNECTTIMEOUT => 30,
            CURLOPT_USERAGENT      => 'Cimeo-MA-Platform/1.0 (contact@cimeo.fr)',
            CURLOPT_NOPROGRESS     => false,
            CURLOPT_PROGRESSFUNCTION => function ($ch, $dlTotal, $dlNow) {
                if ($dlTotal > 0) {
                    $pct = round($dlNow / $dlTotal * 100);
                    $mb  = round($dlNow / 1024 / 1024);
                    // Affichage toutes les 50 Mo
                    if ($dlNow % (50 * 1024 * 1024) < 65536) {
                        $this->line("  {$mb} Mo téléchargés ({$pct}%)...");
                    }
                }
            },
        ]);

        $ok = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        // Sans le message de curl, un echec reseau ne rend que « HTTP 0 » — indiscernable
        // d'un DNS mort, d'un refus TCP ou d'un timeout (mesure le 19/08/2026).
        $curlError = curl_error($ch);
        curl_close($ch);
        fclose($fh);

        if (! $ok || $httpCode !== 200) {
            $this->error("Téléchargement échoué (HTTP {$httpCode})."
                . ($curlError !== '' ? " curl : {$curlError}" : ''));
            Log::error('DECP: téléchargement échoué', [
                'url' => self::CSV_URL, 'http_code' => $httpCode, 'curl_error' => $curlError,
            ]);
            @unlink($dest);
            return null;
        }

        $sizeMo = round(filesize($dest) / 1024 / 1024);
        $this->info("Téléchargement terminé ({$sizeMo} Mo).");
        return $dest;
    }

    private function buildColMap(array $headers): array
    {
        $map = [];
        $explicitUidHeader = null;
        foreach ($headers as $h) {
            $normalized = self::COL_ALIASES[$h] ?? self::COL_ALIASES[strtolower($h)] ?? null;
            if ($normalized === 'uid' && strtolower($h) === 'uid') {
                $explicitUidHeader = $h;
            }
            // Premier match gagne pour les colonnes hors UID.
            // UID explicite est priorisé après boucle si présent.
            // Sinon, l'alias `id` reste un fallback valide vers `uid`.
            if ($normalized && ! isset($map[$normalized])) {
                $map[$normalized] = $h;
            }
        }

        if ($explicitUidHeader !== null) {
            $map['uid'] = $explicitUidHeader;
        }

        // Vérifier les colonnes minimales requises
        if (! isset($map['titulaire_id']) || ! isset($map['uid'])) {
            return [];
        }

        return $map;
    }

    private function extractSiren(string $value): ?string
    {
        $clean = preg_replace('/\D/', '', $value);
        if (strlen($clean) === 14) {
            return substr($clean, 0, 9);
        }
        if (strlen($clean) === 9) {
            return $clean;
        }
        return null;
    }

    private function extractSiret(string $value): ?string
    {
        $clean = preg_replace('/\D/', '', $value);
        return strlen($clean) >= 9 ? substr($clean, 0, 14) : null;
    }

    private function parseAmount(string $value): ?float
    {
        $clean = str_replace([' ', ',', '€'], ['', '.', ''], trim($value));
        return is_numeric($clean) && $clean > 0 ? (float) $clean : null;
    }

    private function parseInt(string $value): ?int
    {
        $clean = (int) trim($value);
        return $clean > 0 ? $clean : null;
    }

    private function parseDate(string $value): ?string
    {
        $value = trim($value);
        if (! $value || $value === '0000-00-00') {
            return null;
        }
        // Formats courants : YYYY-MM-DD, DD/MM/YYYY, DD-MM-YYYY
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value)) {
            return $value;
        }
        if (preg_match('/^(\d{2})[\/\-](\d{2})[\/\-](\d{4})$/', $value, $m)) {
            return "{$m[3]}-{$m[2]}-{$m[1]}";
        }
        return null;
    }

    private function computeDateFin(?string $dateNotif, ?int $dureeMois): ?string
    {
        if (! $dateNotif || ! $dureeMois) {
            return null;
        }
        try {
            return \Carbon\Carbon::parse($dateNotif)->addMonths($dureeMois)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function flush(array $batch, bool $force, bool $dryRun): int
    {
        if ($dryRun) {
            return count($batch);
        }

        $updateCols = ['montant', 'duree_mois', 'date_fin_estimee', 'objet', 'acheteur_siret', 'modification_id', 'updated_at'];

        if ($force) {
            DB::table('public_contracts')->upsert($batch, ['uid'], $updateCols);
            return count($batch);
        } else {
            // insertOrIgnore : skip les doublons uid sans toucher aux existants
            // Retourne le nombre de lignes réellement insérées (pas tentées),
            // en excluant celles ignorées par conflit de contrainte unique (uid notamment).
            return DB::table('public_contracts')->insertOrIgnore($batch);
        }
    }
}
