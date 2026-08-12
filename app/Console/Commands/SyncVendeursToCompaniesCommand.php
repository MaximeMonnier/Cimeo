<?php

namespace App\Console\Commands;

use App\Services\Scoring\VendeurScorer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Crée des entrées dans `companies` pour les SIRENs de `bodacc_scan` qui n'y sont pas encore.
 *
 * Utilise les données SIRENE déjà présentes dans bodacc_scan (enriched_at non null)
 * — aucun appel API. Rapide : INSERT ... SELECT en SQL natif.
 *
 * Deux populations, via `--type` :
 *   - `modification`  (défaut) — vendeurs potentiels du Module Vendeur, fenêtre 24 mois.
 *   - `cession_fonds` — **acquéreurs** (repreneurs) : 155 446 SIREN dont seulement 7,5 % existent
 *     dans `companies`.
 *     ⚠️ Le SIREN porté par une annonce de cession est celui de l'**ACHETEUR**, pas du vendeur :
 *     mesuré en base, `siren = siren_acheteur` sur **171 360 / 171 360 annonces (100 %)**. Le BODACC
 *     publie l'annonce au nom de l'acquéreur ; le cédant n'apparaît que dans le texte libre
 *     (`origineFonds`) et n'est donc pas exploitable de façon structurée.
 *     Comme `financial_data` est rattachée à `companies` via `company_id`, ces repreneurs n'ont pas
 *     de CA exploitable (0,3 %) alors que la donnée existe. Créer leur ligne `companies` PUIS
 *     relancer `datainfogreffe:import-chiffres-cles` rattache le CA. Voir CLAUDE.md §8.3.
 *
 * Après cette commande, lancer `enrich:annuaire` pour combler les noms manquants.
 *
 * Usage :
 *   php artisan bodacc:sync-vendeurs --dry-run
 *   php artisan bodacc:sync-vendeurs
 *   php artisan bodacc:sync-vendeurs --months=12
 *   php artisan bodacc:sync-vendeurs --type=cession_fonds --months=0 --dry-run
 */
class SyncVendeursToCompaniesCommand extends Command
{
    protected $signature = 'bodacc:sync-vendeurs
                            {--type=modification : Population à synchroniser : modification | cession_fonds}
                            {--months=24   : Fenêtre temporelle des signaux (0 = pas de limite de date)}
                            {--batch=10000 : Taille des lots d\'insertion}
                            {--dry-run     : Affiche le bilan sans modifier la BDD}';

    protected $description = 'Crée les companies manquantes depuis bodacc_scan (vendeurs potentiels ou acquéreurs, sans API)';

    /**
     * Réglages par population. `health_status` : 'healthy' est une affirmation qu'on ne peut pas
     * faire sur un acquéreur (on ignore son état) → 'unknown'. `source` distincte pour pouvoir
     * identifier / purger les lignes créées par cette passe.
     */
    private const TYPES = [
        'modification'  => ['health_status' => 'healthy', 'source' => 'bodacc_sync',         'score' => true],
        'cession_fonds' => ['health_status' => 'unknown', 'source' => 'bodacc_sync_cession', 'score' => false],
    ];

    public function handle(VendeurScorer $vendeurScorer): int
    {
        set_time_limit(0);
        ini_set('memory_limit', '512M');

        $type = (string) $this->option('type');
        if (! isset(self::TYPES[$type])) {
            $this->error("Type invalide : {$type}. Valeurs acceptées : " . implode(', ', array_keys(self::TYPES)));
            return self::FAILURE;
        }
        $config = self::TYPES[$type];

        $months  = max(0, (int) $this->option('months'));
        $batch   = max(100, (int) $this->option('batch'));
        $dryRun  = (bool) $this->option('dry-run');

        // --months=0 → aucune borne de date (cas des acquéreurs : tout l'historique 2022-2025).
        $cutoff     = $months > 0 ? now()->subMonths($months)->toDateString() : null;
        $dateClause = $cutoff !== null ? 'AND b.date_publication >= ?' : '';
        $dateParams = $cutoff !== null ? [$cutoff] : [];

        $this->info("📦 Synchronisation bodacc_scan ({$type}) → companies");
        $this->info('   Fenêtre : ' . ($cutoff !== null ? "{$months} mois (depuis {$cutoff})" : 'toutes dates'));
        $this->info("   health_status appliqué : {$config['health_status']} · source : {$config['source']}");
        $this->newLine();

        // Compter les SIRENs à créer
        $total = DB::selectOne("
            SELECT COUNT(DISTINCT b.siren) AS cnt
            FROM bodacc_scan b
            LEFT JOIN companies c ON c.siren = b.siren
            WHERE b.type_annonce = ?
              {$dateClause}
              AND c.siren IS NULL
        ", array_merge([$type], $dateParams))->cnt;

        $alreadyIn = DB::selectOne("
            SELECT COUNT(DISTINCT b.siren) AS cnt
            FROM bodacc_scan b
            INNER JOIN companies c ON c.siren = b.siren
            WHERE b.type_annonce = ?
              {$dateClause}
        ", array_merge([$type], $dateParams))->cnt;

        $this->table(
            ['Métrique', 'Valeur'],
            [
                ["SIREN {$type} (bodacc_scan)", number_format($total + $alreadyIn)],
                ['Déjà dans companies',         number_format($alreadyIn)],
                ['À créer',                     number_format($total)],
            ]
        );

        if ($total === 0) {
            $this->info("✅ Tous les SIREN {$type} sont déjà dans companies.");
            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->warn("⚠️  Mode --dry-run : aucune modification effectuée.");
            $this->info("   Lancer sans --dry-run pour créer {$total} companies.");
            return self::SUCCESS;
        }

        $this->newLine();
        $this->info("⏳ Création en cours par lots de {$batch}...");

        $created    = 0;
        $errors     = 0;
        $newSirens  = [];

        $bar = $this->output->createProgressBar($total);
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% — créés: %message%');
        $bar->setMessage('0');
        $bar->start();

        do {
            try {
                // Pas d'OFFSET : le filtre "c.siren IS NULL" sert de pagination naturelle
                // (les SIRENs insérés disparaissent du résultat au prochain tour)
                $sirens = DB::select("
                    SELECT DISTINCT b.siren
                    FROM bodacc_scan b
                    LEFT JOIN companies c ON c.siren = b.siren
                    WHERE b.type_annonce = ?
                      {$dateClause}
                      AND c.siren IS NULL
                    ORDER BY b.siren
                    LIMIT ?
                ", array_merge([$type], $dateParams, [$batch]));

                if (empty($sirens)) {
                    break;
                }

                $sirenList = implode("','", array_column($sirens, 'siren'));

                // INSERT ... SELECT — prend les données les plus récentes par SIREN
                $inserted = DB::statement("
                    INSERT IGNORE INTO companies
                        (siren, name, naf_code, legal_form, creation_date, address, postal_code,
                         capital, health_status, is_target, source, last_synced_at, created_at, updated_at)
                    SELECT
                        b.siren,
                        MAX(b.raison_sociale)                                        AS name,
                        MAX(b.code_naf)                                              AS naf_code,
                        MAX(COALESCE(b.forme_juridique_inpi, b.forme_juridique))     AS legal_form,
                        MAX(b.date_creation_entreprise)                              AS creation_date,
                        MAX(b.adresse_siege)                                         AS address,
                        MAX(b.code_postal)                                           AS postal_code,
                        MAX(b.capital_social)                                        AS capital,
                        '{$config['health_status']}'                                 AS health_status,
                        0                                                            AS is_target,
                        '{$config['source']}'                                        AS source,
                        NOW()                                                        AS last_synced_at,
                        NOW()                                                        AS created_at,
                        NOW()                                                        AS updated_at
                    FROM bodacc_scan b
                    WHERE b.siren IN ('{$sirenList}')
                    GROUP BY b.siren
                ");

                $batchCount = count($sirens);
                $created   += $batchCount;
                // N'accumuler que jusqu'à 500 SIRENs (seuls les 500 premiers seront scorés)
                if (count($newSirens) < 500) {
                    $remaining = 500 - count($newSirens);
                    $newSirens = array_merge($newSirens, array_slice(array_column($sirens, 'siren'), 0, $remaining));
                }

                $bar->advance($batchCount);
                $bar->setMessage(number_format($created));

                DB::reconnect();

            } catch (\Throwable $e) {
                $errors++;
                $this->newLine();
                $this->warn("Erreur lot: " . $e->getMessage());
                break;
            }
        } while (count($sirens) === $batch);

        $bar->finish();
        $this->newLine(2);

        // Vérification post-insertion
        $finalCount = DB::table('companies')->count();

        $this->info('📈 Résultats :');
        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['Companies créées',          "<fg=green>{$created}</>"],
                ['Erreurs',                   $errors > 0 ? "<fg=red>{$errors}</>" : 0],
                ['Total companies en base',   number_format($finalCount)],
            ]
        );

        // ── Auto-recalcul des scores vendeur pour les nouveaux SIRENs créés ──
        // Uniquement pour la population `modification` : les SIREN de cession sont explicitement
        // exclus du périmètre vendeur (VendeurRepository les retire via LEFT JOIN IS NULL) — les
        // scorer produirait des lignes `vendeur_scores` orphelines.
        // ⚠️ À noter : cette exclusion retire en réalité des ACQUÉREURS (le SIREN d'une cession est
        // celui de l'acheteur, cf. docblock) — comportement préexistant, non modifié ici.
        if ($config['score'] && ! empty($newSirens)) {
            $toScore = array_slice($newSirens, 0, 500);
            $this->info("⏳ Calcul des scores vendeur pour " . count($toScore) . " nouveaux SIRENs...");
            $this->recalculateVendeurScores($toScore, $vendeurScorer);
            $this->info('✅ Scores calculés.');
        }

        $this->newLine();
        $this->info('✅ Synchronisation terminée.');
        $this->newLine();
        $this->line('📌 <comment>Prochaines étapes recommandées :</comment>');
        $this->line('   <info>php artisan enrich:annuaire</info>');
        $this->line('   → comble les noms manquants (60% des nouvelles companies)');
        $this->line('   → rate limit : 300ms/appel, lancer en cron ou avec --limit=');

        return self::SUCCESS;
    }

    /**
     * Recalcule les scores vendeur pour les SIRENs nouvellement créés dans companies.
     * Seuls les SIRENs présents dans bodacc_scan (signaux 24 mois) sont traités.
     * Max 500 recalculs par run — les autres seront couverts par le cron vendeur:calculate-scores (00h30).
     */
    private function recalculateVendeurScores(array $sirens, VendeurScorer $vendeurScorer): void
    {
        $scanYears = array_unique([date('Y'), date('Y') - 1, date('Y') - 2]);

        $vendeurData = DB::table('bodacc_scan AS m')
            ->leftJoin('companies AS c', function ($j) {
                $j->on('c.siren', '=', 'm.siren')->whereNull('c.deleted_at');
            })
            ->select([
                'm.siren',
                DB::raw("MAX(m.raison_sociale) AS raison_sociale"),
                DB::raw("MAX(m.code_naf) AS code_naf"),
                DB::raw("MAX(m.date_naissance_dirigeant) AS date_naissance_dirigeant"),
                DB::raw("MAX(m.date_creation_entreprise) AS date_creation_entreprise"),
                DB::raw("COUNT(DISTINCT m.id) AS nb_signaux"),
                DB::raw("MAX(m.date_publication) AS dernier_signal"),
                DB::raw("MAX(c.id) AS company_id"),
            ])
            ->whereIn('m.siren', $sirens)
            ->whereIn('m.scan_year', $scanYears)
            ->where('m.type_annonce', 'modification')
            ->where('m.date_publication', '>=', DB::raw('DATE_SUB(NOW(), INTERVAL 24 MONTH)'))
            ->whereNotNull('m.siren')
            ->where('m.siren', '!=', '')
            ->groupBy('m.siren')
            ->get();

        if ($vendeurData->isEmpty()) {
            $this->line('  → Aucun des nouveaux SIRENs n\'est un vendeur potentiel actif.');
            return;
        }

        $recalculated = 0;

        foreach ($vendeurData as $row) {
            try {
                $score = $vendeurScorer->score((array) $row);
                DB::table('vendeur_scores')->updateOrInsert(
                    ['siren' => $row->siren],
                    [
                        'score'          => $score->score,
                        'level'          => $score->level,
                        'confidence'     => $score->confidence,
                        'details'        => json_encode($score->criteria, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE) ?: '{}',
                        'recommendation' => $score->recommendation,
                        'calculated_at'  => now(),
                        'updated_at'     => now(),
                        'created_at'     => now(),
                    ]
                );
                $recalculated++;
            } catch (\Throwable $e) {
                $this->warn("  ⚠ Erreur recalcul score {$row->siren} : {$e->getMessage()}");
            }
        }

        $this->info("  → {$recalculated} score(s) vendeur calculé(s) pour les nouvelles companies.");
    }
}
