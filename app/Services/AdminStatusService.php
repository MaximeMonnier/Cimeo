<?php

namespace App\Services;

use App\Models\BodaccScanJob;
use App\Models\EnrichmentLog;
use App\Models\ScanHistory;
use App\Support\CacheKeys;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AdminStatusService
{
    /**
     * TTL des agrégats /admin (OPT-A1, OPTIMISATION.md §4).
     * ≥ 2× l'intervalle du réchauffage (admin:warm-status toutes les 4 min = 240 s) → le cold
     * path (~9,5 s d'agrégation dans la requête HTTP) ne réapparaît jamais entre deux warms.
     */
    const AGGREGATES_TTL = 600;

    public function getStatus(): array
    {
        // Les 3 agrégations lourdes sont calculées en une seule passe chacune, puis mises en cache.
        // Sur cache miss : ~3 requêtes au lieu de ~31. Sur cache hit : 0 requête d'agrégation.
        // Le cache est réchauffé hors requête HTTP par `admin:warm-status` (cron 4 min) — OPT-A1.
        [$companies, $bodacc, $tableCounts] = Cache::remember(CacheKeys::ADMIN_STATUS_AGGREGATES, self::AGGREGATES_TTL, fn () => [
            $this->fetchCompaniesAggregates(),
            $this->fetchBodaccScanAggregates(),
            $this->fetchTableCounts(),
        ]);

        // Données fraîches (logs récents, jobs en cours) — toujours live, pas de cache
        $lastEnrichmentIds = EnrichmentLog::select('source_type', DB::raw('MAX(id) as last_id'))
            ->groupBy('source_type')
            ->pluck('last_id', 'source_type');

        $lastEnrichments = EnrichmentLog::whereIn('id', $lastEnrichmentIds->values())
            ->get(['id', 'source_type', 'status', 'records_added', 'records_updated', 'error_message', 'duration_ms', 'created_at'])
            ->keyBy('source_type');

        $recentErrors = EnrichmentLog::where('status', 'error')
            ->orderByDesc('id')
            ->limit(10)
            ->get(['source_type', 'error_message', 'duration_ms', 'created_at']);

        $scanJobs = BodaccScanJob::orderByDesc('scan_year')
            ->orderBy('type_annonce')
            ->get([
                'id', 'scan_year', 'type_annonce', 'status',
                'last_page_processed', 'total_pages', 'total_records_found',
                'started_at', 'completed_at', 'error_message', 'updated_at',
            ]);

        $scanHistory = ScanHistory::orderByDesc('id')->limit(5)->get();

        return [
            'services'      => $this->buildServices($lastEnrichments, $this->buildServiceCoverageFromAgg($companies)),
            'recent_errors' => $recentErrors,
            'scan_jobs'     => $scanJobs,
            'scan_history'  => $scanHistory,
            'db_stats'      => $this->buildDbStatsFromAgg($companies, $tableCounts),
            'coverage'      => $this->buildCoverageFromAgg($companies, $bodacc, $tableCounts),
            'system'        => $this->buildSystem(),
            'crons'         => $this->buildCrons(),
        ];
    }

    // =========================================================================
    // Agrégations SQL — une requête par domaine (remplace ~31 requêtes séparées)
    // =========================================================================

    /**
     * Une seule requête JOIN remplace 9 COUNT séparés sur la table companies
     * (anciennement : buildServiceCoverage × 7 + buildCoverage × 9 — tous non cachés).
     */
    private function fetchCompaniesAggregates(): \stdClass
    {
        return DB::selectOne("
            SELECT
                SUM(c.deleted_at IS NULL)                                                           AS active,
                SUM(c.deleted_at IS NOT NULL)                                                       AS deleted,
                SUM(c.deleted_at IS NULL AND c.is_target = 1)                                       AS targets,
                SUM(c.deleted_at IS NULL AND c.address IS NOT NULL AND c.address != '')             AS with_address,
                SUM(c.deleted_at IS NULL AND c.inpi_enriched_at IS NOT NULL)                        AS with_inpi,
                SUM(c.deleted_at IS NULL AND c.is_target = 1 AND dr.company_id IS NOT NULL)         AS with_legifrance,
                SUM(c.deleted_at IS NULL AND c.is_target = 1 AND pt.company_id IS NOT NULL)         AS with_timeline,
                SUM(c.deleted_at IS NULL AND c.is_target = 1 AND fd.company_id IS NOT NULL)         AS with_pappers,
                SUM(c.deleted_at IS NULL AND c.is_target = 1 AND co.company_id IS NOT NULL)         AS with_officer
            FROM companies c
            LEFT JOIN (SELECT DISTINCT company_id FROM difficulty_reasons WHERE deleted_at IS NULL) dr ON dr.company_id = c.id
            LEFT JOIN (SELECT DISTINCT company_id FROM procedure_timeline  WHERE deleted_at IS NULL) pt ON pt.company_id = c.id
            LEFT JOIN (SELECT DISTINCT company_id FROM financial_data)                              fd ON fd.company_id = c.id
            LEFT JOIN (SELECT DISTINCT company_id FROM company_officers)                            co ON co.company_id = c.id
        ");
    }

    /**
     * UNION ALL index-friendly. Sur ~1,1M lignes bodacc_scan, le coût dominant venait des
     * COUNT(DISTINCT siren) WHERE col IS NOT NULL : tant que l'index de la colonne filtrée ne
     * couvrait pas `siren`, MySQL faisait un lookup PK aléatoire par ligne matchée (~750k–895k)
     * pour récupérer `siren` → capital_social ≈ 263 s, nom_dirigeant > 220 s, total > 700 s
     * (le timeout PHP coupait avant que le cache puisse se peupler).
     *
     * Fix (migration 2026_05_29_000001) : index couvrants (col, siren) → scan index-only, zéro
     * lookup PK. capital_social : 263 s → 2,1 s ; UNION ALL complet : 701 s → 8,3 s.
     *
     * Règle : COUNT(DISTINCT siren) WHERE col … exige un index (col, siren) couvrant. Sinon :
     *   - total (sans WHERE)        → loose index scan sur l'index siren (~1,4 s, index-only)
     *   - WHERE scan_year = ?       → bodacc_scan_year_type_idx (~150 ms / année)
     *   - WHERE enriched_at IS NULL → bodacc_scan_enriched_at_idx (subset minuscule, ~8 ms)
     *   - WHERE inpi/capital/dirigeant IS NOT NULL → index COUVRANT (col, siren) (~1–3 s chacun)
     */
    private function fetchBodaccScanAggregates(): \stdClass
    {
        $rows = DB::select("
            SELECT 'total_sirens'       AS k, COUNT(DISTINCT siren) AS v FROM bodacc_scan
            UNION ALL SELECT 'total_2025',     COUNT(*)              FROM bodacc_scan WHERE scan_year = 2025
            UNION ALL SELECT 'naf_2025',       COUNT(*)              FROM bodacc_scan WHERE scan_year = 2025 AND code_naf IS NOT NULL AND code_naf != ''
            UNION ALL SELECT 'total_2024',     COUNT(*)              FROM bodacc_scan WHERE scan_year = 2024
            UNION ALL SELECT 'naf_2024',       COUNT(*)              FROM bodacc_scan WHERE scan_year = 2024 AND code_naf IS NOT NULL AND code_naf != ''
            UNION ALL SELECT 'not_enriched',   COUNT(DISTINCT siren) FROM bodacc_scan WHERE enriched_at IS NULL
            UNION ALL SELECT 'enriched_inpi',  COUNT(DISTINCT siren) FROM bodacc_scan WHERE inpi_enriched_at IS NOT NULL
            UNION ALL SELECT 'with_capital',   COUNT(DISTINCT siren) FROM bodacc_scan WHERE capital_social IS NOT NULL
            UNION ALL SELECT 'with_dirigeant', COUNT(DISTINCT siren) FROM bodacc_scan WHERE nom_dirigeant IS NOT NULL
        ");

        $m = collect($rows)->pluck('v', 'k')->map(fn ($v) => (int) $v)->all();

        $result             = new \stdClass();
        $result->total_sirens   = $m['total_sirens']   ?? 0;
        $result->total_2025     = $m['total_2025']     ?? 0;
        $result->naf_2025       = $m['naf_2025']       ?? 0;
        $result->total_2024     = $m['total_2024']     ?? 0;
        $result->naf_2024       = $m['naf_2024']       ?? 0;
        // enriched_sirene = total - not_enriched (IS NULL est petit → index rapide)
        $result->enriched_sirene = $result->total_sirens - ($m['not_enriched'] ?? 0);
        $result->enriched_inpi  = $m['enriched_inpi']  ?? 0;
        $result->with_capital   = $m['with_capital']   ?? 0;
        $result->with_dirigeant = $m['with_dirigeant'] ?? 0;

        return $result;
    }

    /**
     * Un UNION remplace 8 COUNT séparés sur des tables différentes.
     */
    private function fetchTableCounts(): array
    {
        $rows = DB::select("
            SELECT 'bodacc_scan'       AS tbl, COUNT(*) AS cnt FROM bodacc_scan
            UNION ALL SELECT 'opportunity_scores', COUNT(*) FROM opportunity_scores
            UNION ALL SELECT 'company_valuations',  COUNT(*) FROM company_valuations
            UNION ALL SELECT 'enrichment_logs',     COUNT(*) FROM enrichment_logs
            UNION ALL SELECT 'enrichment_errors',   COUNT(*) FROM enrichment_logs WHERE status = 'error'
            UNION ALL SELECT 'rcs_changes_2025',    COUNT(*) FROM rcs_changes_2025
            UNION ALL SELECT 'csv_imports',         COUNT(*) FROM csv_imports
            UNION ALL SELECT 'bodacc_scan_jobs',    COUNT(*) FROM bodacc_scan_jobs
            UNION ALL SELECT 'bodacc_sync_queue',   COUNT(*) FROM bodacc_sync_queue
            UNION ALL SELECT 'listings',            COUNT(*) FROM listings
            UNION ALL SELECT 'listings_resolved',   COUNT(*) FROM listings WHERE siren IS NOT NULL
            UNION ALL SELECT 'ma_news',             COUNT(*) FROM ma_news
            UNION ALL SELECT 'ma_news_relevant',    COUNT(*) FROM ma_news WHERE is_relevant = 1
            UNION ALL SELECT 'ma_news_siren',       COUNT(*) FROM ma_news WHERE siren IS NOT NULL
            UNION ALL SELECT 'vendeur_scores',              COUNT(*) FROM vendeur_scores
            UNION ALL SELECT 'vendeur_tres_probable',        COUNT(*) FROM vendeur_scores WHERE level = 'tres_probable'
            UNION ALL SELECT 'vendeur_probable',             COUNT(*) FROM vendeur_scores WHERE level IN ('tres_probable', 'probable')
            UNION ALL SELECT 'vendeur_listing_detected',     COUNT(DISTINCT l.siren) FROM listings l WHERE l.is_active = 1 AND l.siren IS NOT NULL
        ");

        return collect($rows)->pluck('cnt', 'tbl')->map(fn ($v) => (int) $v)->all();
    }

    // =========================================================================
    // Builders — utilisent les agrégats pré-calculés
    // =========================================================================

    private function buildServiceCoverageFromAgg(\stdClass $c): array
    {
        $total   = (int) $c->active;
        $targets = (int) $c->targets;

        return [
            'annuaire'           => ['label' => 'entreprises avec adresse',                 'value' => (int) $c->with_address,   'total' => $total],
            'legifrance'         => ['label' => 'cibles analysées (raisons de difficulté)', 'value' => (int) $c->with_legifrance, 'total' => $targets],
            'procedure_timeline' => ['label' => 'cibles avec timeline procédure',            'value' => (int) $c->with_timeline,   'total' => $targets],
            'pappers'            => ['label' => 'cibles enrichies (données financières)',    'value' => (int) $c->with_pappers,    'total' => $targets],
            'inpi'               => ['label' => 'entreprises enrichies INPI',                'value' => (int) $c->with_inpi,       'total' => $total],
        ];
    }

    private function buildDbStatsFromAgg(\stdClass $c, array $tableCounts): array
    {
        return [
            ['table' => 'companies',          'label' => 'Entreprises (actives)',      'count' => (int) $c->active],
            ['table' => 'companies',          'label' => 'Entreprises (soft-deleted)', 'count' => (int) $c->deleted],
            ['table' => 'bodacc_scan',        'label' => 'Annonces BODACC scannées',   'count' => $tableCounts['bodacc_scan'] ?? 0],
            ['table' => 'opportunity_scores', 'label' => 'Scores M&A calculés',        'count' => $tableCounts['opportunity_scores'] ?? 0],
            ['table' => 'company_valuations', 'label' => 'Valorisations calculées',    'count' => $tableCounts['company_valuations'] ?? 0],
            ['table' => 'enrichment_logs',    'label' => 'Logs enrichissement',         'count' => $tableCounts['enrichment_logs'] ?? 0],
            ['table' => 'enrichment_logs',    'label' => "Erreurs d'enrichissement",    'count' => $tableCounts['enrichment_errors'] ?? 0],
            ['table' => 'rcs_changes_2025',   'label' => 'Changements RCS 2025',       'count' => $tableCounts['rcs_changes_2025'] ?? 0],
            ['table' => 'csv_imports',        'label' => 'Imports CSV',                 'count' => $tableCounts['csv_imports'] ?? 0],
            ['table' => 'bodacc_scan_jobs',   'label' => 'Jobs de scan BODACC',         'count' => $tableCounts['bodacc_scan_jobs'] ?? 0],
            ['table' => 'bodacc_sync_queue',  'label' => 'File de sync BODACC→SIRENE',  'count' => $tableCounts['bodacc_sync_queue'] ?? 0],
            ['table' => 'listings',           'label' => 'Annonces légales (JAL + RSS)',  'count' => $tableCounts['listings'] ?? 0],
            ['table' => 'listings',           'label' => 'Annonces avec SIREN résolu',   'count' => $tableCounts['listings_resolved'] ?? 0],
            ['table' => 'ma_news',            'label' => 'Articles presse M&A',           'count' => $tableCounts['ma_news'] ?? 0],
            ['table' => 'ma_news',            'label' => 'Articles pertinents',           'count' => $tableCounts['ma_news_relevant'] ?? 0],
            ['table' => 'ma_news',            'label' => 'Articles avec SIREN résolu',    'count' => $tableCounts['ma_news_siren'] ?? 0],
            ['table' => 'vendeur_scores',     'label' => 'Scores vendeur calculés',       'count' => $tableCounts['vendeur_scores'] ?? 0],
            ['table' => 'vendeur_scores',     'label' => 'Très probables (cession)',      'count' => $tableCounts['vendeur_tres_probable'] ?? 0],
        ];
    }

    private function buildCoverageFromAgg(\stdClass $c, \stdClass $bodacc, array $tableCounts): array
    {
        $total    = (int) $c->active;
        $isTarget = (int) $c->targets;
        $scored   = $tableCounts['opportunity_scores'] ?? 0;

        $reprise = $total > 0 ? [
            ['label' => 'Adresse renseignée',                  'value' => (int) $c->with_address,                          'total' => $total,             'color' => 'blue'],
            ['label' => 'Dirigeant connu',                     'value' => (int) $c->with_officer,                          'total' => $isTarget,          'color' => 'indigo'],
            ['label' => 'Score M&A calculé',                   'value' => $scored,                                         'total' => $isTarget,          'color' => 'green'],
            ['label' => 'Valorisation calculée',               'value' => $tableCounts['company_valuations'] ?? 0,         'total' => max(1, $scored),    'color' => 'emerald'],
            ['label' => 'Enrichi INPI',                        'value' => (int) $c->with_inpi,                             'total' => $total,             'color' => 'purple'],
            ['label' => 'Raisons de difficulté (Legifrance)',  'value' => (int) $c->with_legifrance,                       'total' => $isTarget,          'color' => 'cyan'],
            ['label' => 'Timeline procédure',                  'value' => (int) $c->with_timeline,                         'total' => $isTarget,          'color' => 'blue'],
            ['label' => 'Données financières (Pappers)',       'value' => (int) $c->with_pappers,                          'total' => $isTarget,          'color' => 'emerald'],
        ] : [];

        $scanSirens = (int) $bodacc->total_sirens;

        $cessions = $scanSirens > 0 ? [
            ['label' => 'Code NAF renseigné (2025)', 'value' => (int) $bodacc->naf_2025,        'total' => max(1, (int) $bodacc->total_2025), 'color' => 'emerald'],
            ['label' => 'Code NAF renseigné (2024)', 'value' => (int) $bodacc->naf_2024,        'total' => max(1, (int) $bodacc->total_2024), 'color' => 'green'],
            ['label' => 'Enrichi SIRENE',            'value' => (int) $bodacc->enriched_sirene, 'total' => $scanSirens,                       'color' => 'blue'],
            ['label' => 'Enrichi INPI',              'value' => (int) $bodacc->enriched_inpi,   'total' => $scanSirens,                       'color' => 'purple'],
            ['label' => 'Capital social',            'value' => (int) $bodacc->with_capital,    'total' => $scanSirens,                       'color' => 'cyan'],
            ['label' => 'Dirigeant',                 'value' => (int) $bodacc->with_dirigeant,  'total' => $scanSirens,                       'color' => 'indigo'],
        ] : [];

        $nbVendeurScores     = $tableCounts['vendeur_scores'] ?? 0;
        $nbVendeurTresProb   = $tableCounts['vendeur_tres_probable'] ?? 0;
        $nbVendeurProb       = $tableCounts['vendeur_probable'] ?? 0;
        $nbVendeurListings   = $tableCounts['vendeur_listing_detected'] ?? 0;
        $totalVendeurs       = $tableCounts['vendeur_scores'] > 0 ? $nbVendeurScores : 1; // évite division par zéro

        $vendeur = $nbVendeurScores > 0 ? [
            ['label' => 'Score probabilité calculé',   'value' => $nbVendeurScores,   'total' => max(1, $scanSirens),      'color' => 'blue'],
            ['label' => 'Niveau "très probable" (≥70)', 'value' => $nbVendeurTresProb, 'total' => max(1, $nbVendeurScores), 'color' => 'green'],
            ['label' => 'Niveau "probable" ou + (≥50)', 'value' => $nbVendeurProb,     'total' => max(1, $nbVendeurScores), 'color' => 'emerald'],
            ['label' => 'Annonce cession officielle',   'value' => $nbVendeurListings,  'total' => max(1, $nbVendeurScores), 'color' => 'purple'],
        ] : [];

        return [
            'module_reprise'  => ['total' => $total,      'items' => $reprise],
            'module_cessions' => ['total' => $scanSirens, 'items' => $cessions],
            'module_vendeur'  => ['total' => $nbVendeurScores, 'items' => $vendeur],
        ];
    }

    // =========================================================================
    // Méthodes inchangées
    // =========================================================================

    private function buildServices(\Illuminate\Support\Collection $lastEnrichments, array $coverage = []): array
    {
        $defs = [
            [
                'key'         => 'bodacc',
                'name'        => 'BODACC',
                'description' => 'Bulletin Officiel des Annonces Civiles et Commerciales — source primaire des cessions',
                'env_keys'    => [],
                'free'        => true,
                'rate_limit'  => '200 ms entre appels',
                'base_url'    => 'https://bodacc-datadila.opendatasoft.com',
                'log_source'  => null,
            ],
            [
                'key'         => 'sirene',
                'name'        => 'SIRENE (INSEE)',
                'description' => 'Identité légale des entreprises : SIREN, raison sociale, code NAF, adresse',
                'env_keys'    => ['INSEE_API_KEY'],
                'free'        => true,
                'rate_limit'  => '500 ms + pause 60 s si 429',
                'base_url'    => 'https://api.insee.fr',
                'log_source'  => null,
            ],
            [
                'key'         => 'annuaire',
                'name'        => 'Annuaire Entreprises',
                'description' => 'Adresse postale, effectifs, code NAF — données ouvertes gouvernementales',
                'env_keys'    => [],
                'free'        => true,
                'rate_limit'  => '300 ms entre appels',
                'base_url'    => 'https://recherche-entreprises.api.gouv.fr',
                'log_source'  => 'annuaire',
            ],
            [
                'key'         => 'inpi',
                'name'        => 'INPI — RNE',
                'description' => 'Brevets et marques déposées, données du Registre National des Entreprises',
                'env_keys'    => ['INPI_USERNAME', 'INPI_PASSWORD'],
                'free'        => true,
                'rate_limit'  => '10 000 appels / jour',
                'base_url'    => 'https://registre-national-entreprises.inpi.fr',
                'log_source'  => null,
            ],
            [
                'key'         => 'pappers',
                'name'        => 'Pappers',
                'description' => 'Données financières (CA, résultat, EBITDA) et dirigeants — service payant',
                'env_keys'    => ['PAPPERS_API_KEY'],
                'free'        => false,
                'cost'        => '~0,10 € / appel',
                'rate_limit'  => '1 s entre appels',
                'base_url'    => 'https://api.pappers.fr',
                'log_source'  => 'pappers',
            ],
            [
                'key'         => 'legifrance',
                'name'        => 'Raisons de difficulté (BODACC local)',
                'description' => 'Détecte les raisons de difficulté par analyse des annonces BODACC déjà en base (bodacc_announcements.content) — aucun appel API externe.',
                'env_keys'    => [],
                'free'        => true,
                'rate_limit'  => 'Aucune limite — lecture locale uniquement',
                'base_url'    => null,
                'base_label'  => 'bodacc_announcements (table locale)',
                'log_source'  => 'legifrance',
                'note'        => null,
            ],
            [
                'key'         => 'procedure_timeline',
                'name'        => 'Timeline Procédures (BODACC local)',
                'description' => 'Reconstitue la chronologie des procédures collectives en parsant les annonces BODACC déjà en base — aucun appel API externe',
                'env_keys'    => [],
                'free'        => true,
                'rate_limit'  => 'Sans objet (traitement local)',
                'base_url'    => null,
                'base_label'  => 'bodacc_announcements (table locale)',
                'log_source'  => 'boamp',
                'note'        => 'Classe PHP : ProcedureTimelineService. Commande Artisan : enrich:boamp (nom conservé pour compatibilité cron). Pas d\'appel au vrai site BOAMP.',
            ],
            [
                'key'         => 'inpi_open_data',
                'name'        => 'INPI Open Data — Formalités RNE',
                'description' => 'Fichiers bulk INPI stock_RNE_formalites_*.zip (~15 Go) importés localement via inpi:import-formalites → bodacc_scan (nom_dirigeant, date_naissance_dirigeant, capital_social) + companies + company_officers. Importé avr 2026.',
                'env_keys'    => [],
                'free'        => true,
                'rate_limit'  => 'Sans objet — fichiers locaux, aucun appel API',
                'base_url'    => null,
                'base_label'  => 'stock RNE (fichiers locaux storage/app/inpi_formalites/)',
                'log_source'  => null,
                'note'        => 'Import ponctuel via inpi:import-formalites (auto-resume). Complété en continu par bodacc:enrich-inpi (cron 05h) — quota 10k appels/jour.',
            ],
            [
                'key'         => 'datainfogreffe',
                'name'        => 'DataInfogreffe — Chiffres Clés',
                'description' => 'Fichiers CSV opendata.datainfogreffe.fr importés localement via datainfogreffe:import-chiffres-cles → financial_data (CA, résultat, effectifs). Procédure annuelle — télécharger "Chiffres Clés N-1" chaque début d\'année.',
                'env_keys'    => [],
                'free'        => true,
                'rate_limit'  => 'Sans objet — fichiers locaux, aucun appel API',
                'base_url'    => null,
                'base_label'  => 'CSV opendata.datainfogreffe.fr (storage/app/datainfogreffe/)',
                'log_source'  => null,
                'note'        => 'Import annuel. Après import : supprimer les CSV puis relancer scoring:calculate + valuation:calculate.',
            ],
            [
                'key'         => 'decp',
                'name'        => 'DECP — Marchés Publics',
                'description' => 'Données Essentielles de la Commande Publique (data.gouv.fr) — CSV consolidé ~2 Go téléchargé et importé via decp:import → public_contracts (siren, montant, durée, date_fin_estimee, objet). Bonus "revenus contractualisés" dans ValuationCalculator (+5% à +30% selon montant actif).',
                'env_keys'    => [],
                'free'        => true,
                'rate_limit'  => 'Sans objet — téléchargement CSV direct, aucun quota API',
                'base_url'    => 'https://www.data.gouv.fr/datasets/donnees-essentielles-de-la-commande-publique-consolidees-format-tabulaire',
                'base_label'  => 'data.gouv.fr — CSV consolidé (rechargement hebdomadaire lundi 07h30)',
                'log_source'  => null,
                'note'        => 'Cron hebdomadaire (lundi 07h30) : decp:import --force. Après import : relancer valuation:calculate --no-interaction. Table : public_contracts (~15-40k lignes matchées sur 47k SIRENs).',
            ],
        ];

        return array_map(function (array $def) use ($lastEnrichments, $coverage): array {
            $envStatus = [];
            foreach ($def['env_keys'] as $k) {
                $envStatus[$k] = !empty(env($k));
            }
            $configured = empty($def['env_keys'])
                || collect($envStatus)->every(fn ($v) => $v === true);

            $lastLog = isset($def['log_source'])
                ? ($lastEnrichments->get($def['log_source']) ?? null)
                : null;

            return [
                'key'         => $def['key'],
                'name'        => $def['name'],
                'description' => $def['description'],
                'env_keys'    => $envStatus,
                'configured'  => $configured,
                'free'        => $def['free'],
                'cost'        => $def['cost'] ?? null,
                'rate_limit'  => $def['rate_limit'],
                'base_url'    => $def['base_url'],
                'note'        => $def['note'] ?? null,
                'coverage'    => $coverage[$def['key']] ?? null,
                'last_call'   => $lastLog ? [
                    'status'          => $lastLog->status,
                    'records_added'   => $lastLog->records_added,
                    'records_updated' => $lastLog->records_updated,
                    'error_message'   => $lastLog->error_message,
                    'duration_ms'     => $lastLog->duration_ms,
                    'at'              => $lastLog->created_at,
                ] : null,
            ];
        }, $defs);
    }

    private function buildSystem(): array
    {
        return [
            'php_version'        => PHP_VERSION,
            'laravel_version'    => app()->version(),
            'app_env'            => config('app.env'),
            'app_debug'          => (bool) config('app.debug'),
            'queue_driver'       => config('queue.default'),
            'cache_driver'       => config('cache.default'),
            'db_driver'          => config('database.default'),
            'timezone'           => config('app.timezone'),
            'bodacc_max_records' => config('services.bodacc.max_records_per_scan'),
        ];
    }

    private function buildCrons(): array
    {
        return [
            ['name' => 'Scoring Vendeur',            'schedule' => 'Quotidien à 00h30',        'command' => 'vendeur:calculate-scores',                                                   'description' => 'Probabilité de cession (table vendeur_scores) — 8 critères : AgeDirigeant, IntensiteSignaux, TypeSignaux, Anciennete, SecteurCession, RetardDepot, ListingDetected (+20 pts si SIREN dans listings), DissolutionAmiable (+12 pts si dissolution BODACC). Score normalisé sur 100 (total max 147 pts).'],
            ['name' => 'Calcul des scores',         'schedule' => 'Quotidien à 00h',          'command' => 'scoring:calculate',                                                         'description' => 'Score Reprise 0-100'],
            ['name' => 'Calcul valorisations',      'schedule' => 'Quotidien à 01h',          'command' => 'valuation:calculate --only-targets',                                         'description' => 'Fourchette de prix'],
            ['name' => 'SIRENE BODACC 2025',        'schedule' => 'Quotidien à 02h',          'command' => 'bodacc:enrich-sirene --year=2025 --limit=10000 --delay=300',                 'description' => '10 000 SIRENs/jour (~50 min) — Module Cessions 2025'],
            ['name' => 'SIRENE BODACC 2024',        'schedule' => 'Quotidien à 03h',          'command' => 'bodacc:enrich-sirene --year=2024 --limit=10000 --delay=300',                 'description' => '10 000 SIRENs/jour (~50 min) — Module Cessions 2024'],
            ['name' => 'Géocodage adresses',        'schedule' => 'Quotidien à 04h',          'command' => 'enrich:geocode --limit=500',                                                 'description' => 'Coordonnées GPS des entreprises'],
            ['name' => 'Enrichissement INPI bodacc_scan', 'schedule' => 'Quotidien à 05h',    'command' => 'bodacc:enrich-inpi --limit=5000 --session-size=200 --session-pause=600',     'description' => '5 000 SIRENs/jour (~4h35 avec pauses anti-blocage) — quota 10k appels/jour INPI'],
            ['name' => 'Correction NAF manquants',  'schedule' => 'Quotidien à 06h',          'command' => 'bodacc:fix-naf --api-limit=5000',                                            'description' => 'Passes SQL A/B/C (instantanées) + passe D API Annuaire (~25 min) — ~5 000 SIRENs/jour'],
            ['name' => 'Presse M&A',                'schedule' => 'Quotidien à 06h30',        'command' => 'ma:watch-rss',                                                               'description' => '5 sources : La Tribune + Google News M&A + Google News OPA/Bourse + Google News PME + Maddyness → table ma_news. Extraction entités Claude Haiku 4.5 (batch 10, max_tokens 1300) — is_relevant, type_operation, montant, acheteur, cible, ville + Phase B : secteur/is_pme/pays_acheteur. ~49% pertinents, résolution SIREN auto. ~2€/mois.'],
            ['name' => 'Scan BODACC',               'schedule' => 'Quotidien à 11h',          'command' => 'bodacc:scan',                                                                'description' => '7 derniers jours — Module Reprise'],
            ['name' => 'Enrichissement Annuaire',   'schedule' => 'Quotidien à 12h',          'command' => 'enrich:annuaire',                                                            'description' => 'Adresse, effectifs, NAF, dirigeants'],
            ['name' => 'Timeline Procédures',       'schedule' => 'Quotidien à 13h',          'command' => 'enrich:boamp',                                                               'description' => 'Reconstitution timeline depuis annonces BODACC locales'],
            ['name' => 'Enrichissement Legifrance', 'schedule' => 'Quotidien à 14h',          'command' => 'enrich:legifrance',                                                          'description' => 'Raisons de difficulté — lecture locale bodacc_announcements, aucun appel API'],
            ['name' => 'Annonces légales — scrape', 'schedule' => 'Quotidien à 07h',          'command' => 'listings:scrape --source=all',                                               'description' => 'JAL annonces-legales.fr + Greffes lelegaliste.fr + Transentreprise RSS → table listings. JAL : SIREN direct ~81%. Greffe : SIREN cédant direct ~97% (mesuré 2026-05-25 : 149 annonces, 145 SIREN). ⚠️ CGU Transentreprise : usage personnel uniquement.'],
            ['name' => 'Annonces légales — SIREN',  'schedule' => 'Quotidien à 08h',          'command' => 'listings:resolve-sirens --source=all --limit=200',                           'description' => 'Résolution SIREN différée pour les listings sans SIREN via Annuaire Entreprises (300ms/appel, max 200/run).'],
            ['name' => 'Marchés publics DECP',      'schedule' => 'Hebdomadaire (lun. 07h30)', 'command' => 'decp:import --force',                                                       'description' => 'Téléchargement CSV ~2 Go + import public_contracts — rechargement complet hebdomadaire'],
            ['name' => 'Annonces légales — cleanup','schedule' => 'Hebdomadaire (dim. 09h)',   'command' => 'listings:cleanup --source=all --limit=500',                                  'description' => 'Vérification HTTP 404 des URLs actives → marque is_active=false si annonce retirée.'],
            ['name' => 'Purge logs enrichissement', 'schedule' => 'Hebdomadaire (dim. 04h30)', 'command' => 'logs:purge --days=30 --execute',                                            'description' => 'Supprime les logs enrichissement de plus de 30 jours'],
            ['name' => 'Purge entreprises',         'schedule' => '1er du mois à 03h30',      'command' => 'companies:purge --days=90',                                                  'description' => 'Suppression définitive des soft-deleted (90 jours)'],
        ];
    }
}
