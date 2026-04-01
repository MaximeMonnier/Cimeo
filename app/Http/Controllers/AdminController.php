<?php

namespace App\Http\Controllers;

use App\Models\BodaccScanJob;
use App\Models\EnrichmentLog;
use App\Models\ScanHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AdminController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin');
    }

    public function status(): JsonResponse
    {
        $coverage = $this->buildServiceCoverage();
        // Dernier enrichissement par source
        $lastEnrichmentIds = EnrichmentLog::select('source_type', DB::raw('MAX(id) as last_id'))
            ->groupBy('source_type')
            ->pluck('last_id', 'source_type');

        $lastEnrichments = EnrichmentLog::whereIn('id', $lastEnrichmentIds->values())
            ->get(['id', 'source_type', 'status', 'records_added', 'records_updated', 'error_message', 'duration_ms', 'created_at'])
            ->keyBy('source_type');

        // Erreurs récentes (toutes sources)
        $recentErrors = EnrichmentLog::where('status', 'error')
            ->orderByDesc('id')
            ->limit(10)
            ->get(['source_type', 'error_message', 'duration_ms', 'created_at']);

        // Scan jobs BODACC (multi-années)
        $scanJobs = BodaccScanJob::orderByDesc('scan_year')
            ->orderBy('type_annonce')
            ->get([
                'id', 'scan_year', 'type_annonce', 'status',
                'last_page_processed', 'total_pages', 'total_records_found',
                'started_at', 'completed_at', 'error_message', 'updated_at',
            ]);

        // Historique scans Module Reprise
        $scanHistory = ScanHistory::orderByDesc('id')->limit(5)->get();

        return response()->json([
            'services'         => $this->buildServices($lastEnrichments, $coverage),
            'recent_errors'    => $recentErrors,
            'scan_jobs'        => $scanJobs,
            'scan_history'     => $scanHistory,
            'db_stats'         => $this->buildDbStats(),
            'coverage'         => $this->buildCoverage(),
            'system'           => $this->buildSystem(),
            'crons'            => $this->buildCrons(),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────

    private function buildServiceCoverage(): array
    {
        $totalCompanies = DB::table('companies')->whereNull('deleted_at')->count();
        $totalTargets   = DB::table('companies')->whereNull('deleted_at')->where('is_target', true)->count();

        return [
            'annuaire' => [
                'label' => 'entreprises avec adresse',
                'value' => DB::table('companies')->whereNull('deleted_at')
                    ->whereNotNull('address')->where('address', '!=', '')->count(),
                'total' => $totalCompanies,
            ],
            'legifrance' => [
                'label' => 'cibles analysées (raisons de difficulté)',
                'value' => DB::table('companies')->whereNull('deleted_at')
                    ->where('is_target', true)
                    ->whereExists(fn ($q) => $q->from('difficulty_reasons')->whereColumn('difficulty_reasons.company_id', 'companies.id'))
                    ->count(),
                'total' => $totalTargets,
            ],
            'procedure_timeline' => [
                'label' => 'cibles avec timeline procédure',
                'value' => DB::table('companies')->whereNull('deleted_at')
                    ->where('is_target', true)
                    ->whereExists(fn ($q) => $q->from('procedure_timeline')->whereColumn('procedure_timeline.company_id', 'companies.id'))
                    ->count(),
                'total' => $totalTargets,
            ],
            'pappers' => [
                'label' => 'cibles enrichies (données financières)',
                'value' => DB::table('companies')->whereNull('deleted_at')
                    ->where('is_target', true)
                    ->whereExists(fn ($q) => $q->from('financial_data')->whereColumn('financial_data.company_id', 'companies.id'))
                    ->count(),
                'total' => $totalTargets,
            ],
            'inpi' => [
                'label' => 'entreprises enrichies INPI',
                'value' => DB::table('companies')->whereNull('deleted_at')
                    ->whereNotNull('inpi_enriched_at')->count(),
                'total' => $totalCompanies,
            ],
        ];
    }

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
                'description' => 'Détecte les raisons de difficulté par analyse des annonces BODACC déjà en base (bodacc_announcements.content) — aucun appel API externe. L\'API DILA/PISTE reste disponible pour d\'autres usages (getArticle, searchCode…).',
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
        ];

        return array_map(function (array $def) use ($lastEnrichments, $coverage): array {
            // Clés env configurées
            $envStatus = [];
            foreach ($def['env_keys'] as $k) {
                $envStatus[$k] = !empty(env($k));
            }
            $configured = empty($def['env_keys'])
                || collect($envStatus)->every(fn($v) => $v === true);

            // Dernier log d'enrichissement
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

    private function buildDbStats(): array
    {
        return [
            ['table' => 'companies',          'label' => 'Entreprises (actives)',    'count' => DB::table('companies')->whereNull('deleted_at')->count()],
            ['table' => 'companies',          'label' => 'Entreprises (soft-deleted)','count' => DB::table('companies')->whereNotNull('deleted_at')->count()],
            ['table' => 'bodacc_scan',        'label' => 'Annonces BODACC scannées', 'count' => DB::table('bodacc_scan')->count()],
            ['table' => 'opportunity_scores', 'label' => 'Scores M&A calculés',      'count' => DB::table('opportunity_scores')->count()],
            ['table' => 'company_valuations', 'label' => 'Valorisations calculées',  'count' => DB::table('company_valuations')->count()],
            ['table' => 'enrichment_logs',    'label' => 'Logs enrichissement',       'count' => DB::table('enrichment_logs')->count()],
            ['table' => 'enrichment_logs',    'label' => 'Erreurs d\'enrichissement', 'count' => DB::table('enrichment_logs')->where('status', 'error')->count()],
            ['table' => 'rcs_changes_2025',   'label' => 'Changements RCS 2025',     'count' => DB::table('rcs_changes_2025')->count()],
            ['table' => 'csv_imports',        'label' => 'Imports CSV',               'count' => DB::table('csv_imports')->count()],
            ['table' => 'bodacc_scan_jobs',   'label' => 'Jobs de scan BODACC',       'count' => DB::table('bodacc_scan_jobs')->count()],
        ];
    }

    private function buildCoverage(): array
    {
        // ── Module Reprise (table companies) ──────────────────────────────────
        $total    = DB::table('companies')->whereNull('deleted_at')->count();
        $isTarget = DB::table('companies')->whereNull('deleted_at')->where('is_target', true)->count();
        $scored   = DB::table('opportunity_scores')->count();

        $reprise = $total > 0 ? [
            [
                'label'  => 'Adresse renseignée',
                'value'  => DB::table('companies')->whereNull('deleted_at')->whereNotNull('address')->where('address', '!=', '')->count(),
                'total'  => $total,
                'color'  => 'blue',
            ],
            [
                'label'  => 'Dirigeant connu',
                'value'  => DB::table('companies')->whereNull('deleted_at')->where('is_target', true)->whereExists(function ($q) {
                    $q->from('company_officers')->whereColumn('company_officers.company_id', 'companies.id');
                })->count(),
                'total'  => $isTarget,
                'color'  => 'indigo',
            ],
            [
                'label'  => 'Score M&A calculé',
                'value'  => $scored,
                'total'  => $isTarget,
                'color'  => 'green',
            ],
            [
                'label'  => 'Valorisation calculée',
                'value'  => DB::table('company_valuations')->count(),
                'total'  => $scored > 0 ? $scored : 1,
                'color'  => 'emerald',
            ],
            [
                'label'  => 'Enrichi INPI',
                'value'  => DB::table('companies')->whereNull('deleted_at')->whereNotNull('inpi_enriched_at')->count(),
                'total'  => $total,
                'color'  => 'purple',
            ],
            [
                'label'  => 'Raisons de difficulté (Legifrance)',
                'value'  => DB::table('companies')->whereNull('deleted_at')
                    ->where('is_target', true)
                    ->whereExists(fn ($q) => $q->from('difficulty_reasons')->whereColumn('difficulty_reasons.company_id', 'companies.id'))
                    ->count(),
                'total'  => $isTarget,
                'color'  => 'cyan',
            ],
            [
                'label'  => 'Timeline procédure',
                'value'  => DB::table('companies')->whereNull('deleted_at')
                    ->where('is_target', true)
                    ->whereExists(fn ($q) => $q->from('procedure_timeline')->whereColumn('procedure_timeline.company_id', 'companies.id'))
                    ->count(),
                'total'  => $isTarget,
                'color'  => 'blue',
            ],
            [
                'label'  => 'Données financières (Pappers)',
                'value'  => DB::table('companies')->whereNull('deleted_at')
                    ->where('is_target', true)
                    ->whereExists(fn ($q) => $q->from('financial_data')->whereColumn('financial_data.company_id', 'companies.id'))
                    ->count(),
                'total'  => $isTarget,
                'color'  => 'emerald',
            ],
        ] : [];

        // ── Module Cessions (table bodacc_scan) ───────────────────────────────
        $scanSirens    = DB::table('bodacc_scan')->distinct()->count('siren');
        $scanInpi      = DB::table('bodacc_scan')->whereNotNull('inpi_enriched_at')->distinct()->count('siren');
        $scanCapital   = DB::table('bodacc_scan')->whereNotNull('capital_social')->distinct()->count('siren');
        $scanDirigeant = DB::table('bodacc_scan')->whereNotNull('nom_dirigeant')->distinct()->count('siren');

        // Couverture NAF par année (sur le total des enregistrements, pas des SIRENs distincts)
        $naf2025Total   = DB::table('bodacc_scan')->where('scan_year', 2025)->count();
        $naf2025WithNaf = DB::table('bodacc_scan')->where('scan_year', 2025)
            ->whereNotNull('code_naf')->where('code_naf', '!=', '')->count();

        $naf2024Total   = DB::table('bodacc_scan')->where('scan_year', 2024)->count();
        $naf2024WithNaf = DB::table('bodacc_scan')->where('scan_year', 2024)
            ->whereNotNull('code_naf')->where('code_naf', '!=', '')->count();

        $cessions = $scanSirens > 0 ? [
            [
                'label'  => 'Code NAF renseigné (2025)',
                'value'  => $naf2025WithNaf,
                'total'  => max(1, $naf2025Total),
                'color'  => 'emerald',
            ],
            [
                'label'  => 'Code NAF renseigné (2024)',
                'value'  => $naf2024WithNaf,
                'total'  => max(1, $naf2024Total),
                'color'  => 'green',
            ],
            [
                'label'  => 'Enrichi SIRENE',
                'value'  => DB::table('bodacc_scan')->whereNotNull('enriched_at')->distinct()->count('siren'),
                'total'  => $scanSirens,
                'color'  => 'blue',
            ],
            [
                'label'  => 'Enrichi INPI',
                'value'  => $scanInpi,
                'total'  => $scanSirens,
                'color'  => 'purple',
            ],
            [
                'label'  => 'Capital social',
                'value'  => $scanCapital,
                'total'  => $scanSirens,
                'color'  => 'cyan',
            ],
            [
                'label'  => 'Dirigeant',
                'value'  => $scanDirigeant,
                'total'  => $scanSirens,
                'color'  => 'indigo',
            ],
        ] : [];

        return [
            'module_reprise'  => ['total' => $total,      'items' => $reprise],
            'module_cessions' => ['total' => $scanSirens, 'items' => $cessions],
        ];
    }

    private function buildSystem(): array
    {
        return [
            'php_version'     => PHP_VERSION,
            'laravel_version' => app()->version(),
            'app_env'         => config('app.env'),
            'app_debug'       => (bool) config('app.debug'),
            'queue_driver'    => config('queue.default'),
            'cache_driver'    => config('cache.default'),
            'db_driver'       => config('database.default'),
            'timezone'        => config('app.timezone'),
            'bodacc_max_records' => config('services.bodacc.max_records_per_scan'),
        ];
    }

    private function buildCrons(): array
    {
        return [
            ['name' => 'Calcul des scores',              'schedule' => 'Quotidien à 00h',   'command' => 'scoring:calculate',                        'description' => 'Score M&A 0-100'],
            ['name' => 'Calcul valorisations',           'schedule' => 'Quotidien à 01h',   'command' => 'valuation:calculate --only-targets',        'description' => 'Fourchette de prix'],
            ['name' => 'SIRENE BODACC 2025',             'schedule' => 'Quotidien à 02h',   'command' => 'bodacc:enrich-sirene --year=2025 --limit=10000 --delay=300', 'description' => '10 000 SIRENs/jour (~50 min) — Module Cessions 2025'],
            ['name' => 'SIRENE BODACC 2024',             'schedule' => 'Quotidien à 03h',   'command' => 'bodacc:enrich-sirene --year=2024 --limit=10000 --delay=300', 'description' => '10 000 SIRENs/jour (~50 min) — Module Cessions 2024'],
            ['name' => 'Géocodage adresses',             'schedule' => 'Quotidien à 04h',   'command' => 'enrich:geocode --limit=500',                'description' => 'Coordonnées GPS des entreprises'],
            ['name' => 'Enrichissement INPI',            'schedule' => 'Quotidien à 05h',   'command' => 'companies:enrich-inpi --limit=4000',        'description' => 'Capital, dirigeant, bilans PDF (is_target)'],
            ['name' => 'Scan BODACC',                    'schedule' => 'Quotidien à 11h',   'command' => 'bodacc:scan',                               'description' => '7 derniers jours — Module Reprise'],
            ['name' => 'Enrichissement Annuaire',        'schedule' => 'Quotidien à 12h',   'command' => 'enrich:annuaire',                           'description' => 'Adresse, effectifs, NAF, dirigeants'],
            ['name' => 'Timeline Procédures',            'schedule' => 'Quotidien à 13h',   'command' => 'enrich:boamp',                             'description' => 'Reconstitution timeline depuis annonces BODACC locales'],
            ['name' => 'Enrichissement Legifrance',      'schedule' => 'Quotidien à 14h',   'command' => 'enrich:legifrance',                         'description' => 'Raisons de difficulté'],
            ['name' => 'Purge entreprises',              'schedule' => '1er du mois à 03h30','command' => 'companies:purge --days=90',                'description' => 'Suppression définitive des soft-deleted'],
        ];
    }
}
