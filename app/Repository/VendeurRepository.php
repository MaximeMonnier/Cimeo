<?php

namespace App\Repository;

use App\Services\NafService;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class VendeurRepository
{
    private string $familleSql;

    public function __construct(private NafService $nafService)
    {
        $this->familleSql = $nafService->buildFamilleSQL('code_naf', withDot: false);
    }

    // =========================================================================
    // Dashboard
    // =========================================================================

    /**
     * Stats rapides du Module Vendeur — une seule requête SQL (Pattern 6).
     */
    public function getStats(): array
    {
        return Cache::remember('vendeur.stats.v1', 900, function () {
            $row = DB::selectOne("
                SELECT
                    COUNT(DISTINCT siren)                                                                 AS total_vendeurs,
                    SUM(has_direction)                                                                    AS avec_changement_direction,
                    SUM(has_capital)                                                                      AS avec_modification_capital,
                    SUM(has_siege)                                                                        AS avec_changement_siege
                FROM (
                    SELECT
                        siren,
                        MAX(CASE WHEN lower_modif LIKE '%dirigeant%' OR lower_modif LIKE '%administrat%' OR lower_modif LIKE '%gérant%' THEN 1 ELSE 0 END) AS has_direction,
                        MAX(CASE WHEN lower_modif LIKE '%capital%'   THEN 1 ELSE 0 END) AS has_capital,
                        MAX(CASE WHEN lower_modif LIKE '%siège%' OR lower_modif LIKE '%siege%' THEN 1 ELSE 0 END) AS has_siege
                    FROM (
                        SELECT
                            siren,
                            LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.modificationsgenerales')), '')) AS lower_modif
                        FROM bodacc_scan
                        WHERE type_annonce = 'modification'
                          AND date_publication >= DATE_SUB(NOW(), INTERVAL 24 MONTH)
                          AND siren IS NOT NULL AND siren != ''
                          AND siren NOT IN (
                              SELECT DISTINCT siren FROM bodacc_scan
                              WHERE type_annonce = 'cession_fonds' AND scan_year IN (2024, 2025)
                          )
                    ) base
                    GROUP BY siren
                ) agg
            ");

            $nbAcq = DB::table('bodacc_scan')
                ->whereIn('scan_year', [2024, 2025])
                ->where('type_annonce', 'cession_fonds')
                ->whereNotNull('bodacc_raw')
                ->whereRaw("JSON_EXTRACT(bodacc_raw, '$.fields.listepersonnes') IS NOT NULL")
                ->distinct('siren')
                ->count('siren');

            $total = (int) ($row->total_vendeurs ?? 0);

            return [
                'total_vendeurs'            => $total,
                'avec_changement_direction' => (int) ($row->avec_changement_direction ?? 0),
                'avec_modification_capital' => (int) ($row->avec_modification_capital ?? 0),
                'avec_changement_siege'     => (int) ($row->avec_changement_siege ?? 0),
                'nb_acquereurs'             => $nbAcq,
                'pct_direction'             => $total > 0 ? round(($row->avec_changement_direction / $total) * 100, 1) : 0.0,
                'pct_capital'               => $total > 0 ? round(($row->avec_modification_capital / $total) * 100, 1) : 0.0,
                'pct_siege'                 => $total > 0 ? round(($row->avec_changement_siege / $total) * 100, 1) : 0.0,
            ];
        });
    }

    /**
     * Top N vendeurs potentiels par nb de signaux (pour le Dashboard).
     */
    public function getTopVendeurs(int $limit = 10): Collection
    {
        return Cache::remember("vendeur.top_{$limit}.v1", 900, function () use ($limit) {
            $rows = DB::table('bodacc_scan AS m')
                ->select([
                    'm.siren',
                    DB::raw("MAX(COALESCE(
                        NULLIF(TRIM(m.raison_sociale), ''),
                        NULLIF(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.commercant')), ''),
                        JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.denomination'))
                    )) AS raison_sociale"),
                    DB::raw('MAX(m.code_naf) AS code_naf'),
                    DB::raw('MAX(m.date_naissance_dirigeant) AS date_naissance_dirigeant'),
                    DB::raw('MAX(m.nom_dirigeant) AS nom_dirigeant'),
                    DB::raw('LEFT(MAX(m.code_postal), 2) AS code_postal'),
                    DB::raw('COUNT(*) AS nb_signaux'),
                    DB::raw('MAX(m.date_publication) AS dernier_signal'),
                ])
                ->where('m.type_annonce', 'modification')
                ->where('m.date_publication', '>=', DB::raw('DATE_SUB(NOW(), INTERVAL 24 MONTH)'))
                ->whereNotNull('m.siren')
                ->where('m.siren', '!=', '')
                ->whereNotIn('m.siren', function ($sub) {
                    $sub->select('siren')
                        ->from('bodacc_scan')
                        ->where('type_annonce', 'cession_fonds')
                        ->whereIn('scan_year', [2024, 2025]);
                })
                ->groupBy('m.siren')
                ->orderByDesc('nb_signaux')
                ->limit($limit)
                ->get();

            return $this->attachOpportunityData($rows);
        });
    }

    // =========================================================================
    // Vendeurs potentiels paginés
    // =========================================================================

    /**
     * Liste filtrée et paginée des vendeurs potentiels.
     *
     * @param array $filters keys: famille, departement, age_min, age_max, nb_signaux_min, has_score, search, page
     */
    public function getVendeursPotentiels(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        $page = max(1, (int) ($filters['page'] ?? 1));

        $query = DB::table('bodacc_scan AS m')
            ->select([
                'm.siren',
                DB::raw("MAX(COALESCE(
                    NULLIF(TRIM(m.raison_sociale), ''),
                    NULLIF(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.commercant')), ''),
                    JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.denomination'))
                )) AS raison_sociale"),
                DB::raw('MAX(m.code_naf) AS code_naf'),
                DB::raw('MAX(m.date_naissance_dirigeant) AS date_naissance_dirigeant'),
                DB::raw('MAX(m.nom_dirigeant) AS nom_dirigeant'),
                DB::raw('MAX(m.fonction_dirigeant) AS fonction_dirigeant'),
                DB::raw('LEFT(MAX(m.code_postal), 2) AS code_postal'),
                DB::raw('COUNT(*) AS nb_signaux'),
                DB::raw('MAX(m.date_publication) AS dernier_signal'),
                DB::raw("GROUP_CONCAT(DISTINCT
                    CASE
                        WHEN LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.modificationsgenerales')), '')) LIKE '%dirigeant%'
                          OR LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.modificationsgenerales')), '')) LIKE '%administrat%'
                          OR LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.modificationsgenerales')), '')) LIKE '%gérant%'
                            THEN 'direction'
                        WHEN LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.modificationsgenerales')), '')) LIKE '%capital%'
                            THEN 'capital'
                        WHEN LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.modificationsgenerales')), '')) LIKE '%siège%'
                          OR LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.modificationsgenerales')), '')) LIKE '%siege%'
                            THEN 'siege'
                        WHEN LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.modificationsgenerales')), '')) LIKE '%activit%'
                            THEN 'activite'
                        ELSE 'autre'
                    END
                ORDER BY m.date_publication DESC SEPARATOR ','
                ) AS types_signaux"),
            ])
            ->where('m.type_annonce', 'modification')
            ->where('m.date_publication', '>=', DB::raw('DATE_SUB(NOW(), INTERVAL 24 MONTH)'))
            ->whereNotNull('m.siren')
            ->where('m.siren', '!=', '')
            ->whereNotIn('m.siren', function ($sub) {
                $sub->select('siren')
                    ->from('bodacc_scan')
                    ->where('type_annonce', 'cession_fonds')
                    ->whereIn('scan_year', [2024, 2025]);
            });

        // Filtre famille NAF
        if (!empty($filters['famille'])) {
            $query->whereRaw($this->familleSql . ' = ?', [$filters['famille']]);
        }

        // Filtre département (2 premiers chiffres du code postal)
        if (!empty($filters['departement'])) {
            $query->where('m.code_postal', 'LIKE', substr($filters['departement'], 0, 2) . '%');
        }

        // Filtre recherche texte
        if (!empty($filters['search'])) {
            $search = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($filters['search']));
            $query->where(function ($q) use ($search) {
                $q->where('m.raison_sociale', 'LIKE', "%{$search}%")
                  ->orWhere('m.siren', 'LIKE', "%{$search}%");
            });
        }

        // Filtre has_score : uniquement les SIRENs présents dans opportunity_scores
        if (!empty($filters['has_score'])) {
            $query->whereExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('companies')
                    ->join('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
                    ->whereNull('companies.deleted_at')
                    ->whereColumn('companies.siren', 'm.siren');
            });
        }

        $query->groupBy('m.siren');

        // HAVING : nb_signaux_min
        if (!empty($filters['nb_signaux_min'])) {
            $query->havingRaw('nb_signaux >= ?', [(int) $filters['nb_signaux_min']]);
        }

        // HAVING : filtres âge dirigeant (format INPI "YYYY-MM")
        if (!empty($filters['age_min'])) {
            $query->havingRaw(
                "MAX(m.date_naissance_dirigeant) IS NOT NULL
                 AND TIMESTAMPDIFF(YEAR, STR_TO_DATE(CONCAT(MAX(m.date_naissance_dirigeant), '-01'), '%Y-%m-%d'), NOW()) >= ?",
                [(int) $filters['age_min']]
            );
        }
        if (!empty($filters['age_max'])) {
            $query->havingRaw(
                "MAX(m.date_naissance_dirigeant) IS NOT NULL
                 AND TIMESTAMPDIFF(YEAR, STR_TO_DATE(CONCAT(MAX(m.date_naissance_dirigeant), '-01'), '%Y-%m-%d'), NOW()) <= ?",
                [(int) $filters['age_max']]
            );
        }

        $total = (clone $query)->count(DB::raw('DISTINCT m.siren'));

        $rows = (clone $query)
            ->orderByDesc('nb_signaux')
            ->orderByDesc('dernier_signal')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();

        $rows = $this->attachOpportunityData($rows);

        return new LengthAwarePaginator($rows, $total, $perPage, $page, [
            'path' => '/module-vendeur/vendeurs',
        ]);
    }

    // =========================================================================
    // Acheteurs actifs (migré depuis CessionsRepository)
    // =========================================================================

    /**
     * Top acquéreurs actifs identifiés dans les annonces BODACC cession_fonds.
     *
     * @param array $filters keys: year, famille, top
     */
    public function getAcquereurs(array $filters): array
    {
        $year        = in_array((int) ($filters['year'] ?? 2025), [2024, 2025]) ? (int) ($filters['year'] ?? 2025) : 2025;
        $famille     = $filters['famille'] ?? '';
        $top         = min(50, max(5, (int) ($filters['top'] ?? 20)));
        $cessionType = $filters['cession_type'] ?? null;

        $cacheKey = "vendeur.acquereurs_v1_{$year}_" . md5((string) $famille . ($cessionType ? ('_ct_' . $cessionType) : '')) . "_{$top}";

        return Cache::remember($cacheKey, 1800, function () use ($year, $famille, $top, $cessionType) {
            $query = DB::table('bodacc_scan')
                ->where('scan_year', $year)
                ->where('type_annonce', 'cession_fonds')
                ->whereNotIn('sous_type', ['rectificatif', 'annulation'])
                ->whereNotNull('bodacc_raw')
                ->selectRaw("
                    JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.listepersonnes')) AS lp_str,
                    code_naf,
                    LEFT(code_postal, 2) AS dept
                ");

            if ($famille) {
                $query->whereRaw($this->familleSql . ' = ?', [$famille]);
            }
            if ($cessionType) {
                $query->where('cession_type', $cessionType);
            }

            $acquereurs = [];

            $query->orderBy('id')->chunk(2000, function ($rows) use (&$acquereurs) {
                foreach ($rows as $row) {
                    $lp = json_decode($row->lp_str ?? '', true);
                    if (!is_array($lp)) {
                        continue;
                    }
                    $personne = $lp['personne'] ?? null;
                    if (!$personne) {
                        continue;
                    }
                    $denom = trim($personne['denomination'] ?? '');
                    if ($denom === '') {
                        continue;
                    }
                    $siren        = str_replace(' ', '', $personne['numeroImmatriculation']['numeroIdentification'] ?? '');
                    $typePersonne = $personne['typePersonne'] ?? 'pm';

                    if ($siren !== '') {
                        $key = 'siren:' . $siren;
                    } else {
                        $normalizedDenom = mb_strtolower(trim(preg_replace('/\s+/', ' ', $denom)));
                        $key             = 'type:' . $typePersonne . '|denom:' . $normalizedDenom;
                    }

                    if (!isset($acquereurs[$key])) {
                        $acquereurs[$key] = ['nom' => $denom, 'siren' => $siren, 'type_personne' => $typePersonne, 'count' => 0, 'depts' => []];
                    }
                    $acquereurs[$key]['count']++;
                    if ($row->dept) {
                        $acquereurs[$key]['depts'][$row->dept] = ($acquereurs[$key]['depts'][$row->dept] ?? 0) + 1;
                    }
                }
            });

            usort($acquereurs, fn ($a, $b) => $b['count'] - $a['count']);

            $result = array_values(array_map(function ($a) {
                arsort($a['depts']);
                $a['top_departement'] = array_key_first($a['depts']) ?? null;
                $a['nb_departements'] = count($a['depts']);
                unset($a['depts']);
                return $a;
            }, array_slice($acquereurs, 0, $top)));

            $sirensAcq = array_filter(array_column($result, 'siren'));
            $inDbAcq   = $sirensAcq
                ? DB::table('companies')->whereIn('siren', array_values($sirensAcq))->whereNull('deleted_at')->pluck('siren')->flip()->all()
                : [];

            foreach ($result as &$row) {
                $row['in_db'] = $row['siren'] !== '' && isset($inDbAcq[$row['siren']]);
            }
            unset($row);

            return $result;
        });
    }

    // =========================================================================
    // Données filtres
    // =========================================================================

    public function getDistinctFamilles(): array
    {
        return Cache::remember('vendeur.familles.v1', 3600, function () {
            return DB::table('bodacc_scan')
                ->where('type_annonce', 'modification')
                ->where('date_publication', '>=', DB::raw('DATE_SUB(NOW(), INTERVAL 24 MONTH)'))
                ->whereNotNull('code_naf')
                ->where('code_naf', '!=', '')
                ->selectRaw($this->familleSql . ' AS famille')
                ->distinct()
                ->orderBy('famille')
                ->pluck('famille')
                ->filter()
                ->values()
                ->toArray();
        });
    }

    public function getDistinctDepartements(): array
    {
        return Cache::remember('vendeur.departements.v1', 3600, function () {
            return DB::table('bodacc_scan')
                ->where('type_annonce', 'modification')
                ->where('date_publication', '>=', DB::raw('DATE_SUB(NOW(), INTERVAL 24 MONTH)'))
                ->whereNotNull('code_postal')
                ->where('code_postal', '!=', '')
                ->selectRaw('LEFT(code_postal, 2) AS departement')
                ->distinct()
                ->orderBy('departement')
                ->pluck('departement')
                ->filter()
                ->values()
                ->toArray();
        });
    }

    // =========================================================================
    // Helpers privés
    // =========================================================================

    private function attachOpportunityData(Collection $rows): Collection
    {
        $sirens = $rows->pluck('siren')->filter()->unique()->values()->toArray();

        if (empty($sirens)) {
            return $rows->map(function ($row) {
                $row->company_id        = null;
                $row->opportunity_score = null;
                $row->opportunity_level = null;
                return $row;
            });
        }

        $oppMap = DB::table('companies')
            ->leftJoin('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
            ->whereNull('companies.deleted_at')
            ->where('companies.is_target', true)
            ->whereIn('companies.siren', $sirens)
            ->select([
                'companies.siren',
                'companies.id as company_id',
                'opportunity_scores.score as opportunity_score',
                'opportunity_scores.level as opportunity_level',
            ])
            ->get()
            ->keyBy('siren');

        return $rows->map(function ($row) use ($oppMap) {
            $opp = $oppMap[$row->siren] ?? null;
            $row->company_id        = $opp?->company_id;
            $row->opportunity_score = $opp?->opportunity_score;
            $row->opportunity_level = $opp?->opportunity_level;
            return $row;
        });
    }

    private function calcAge(?string $dateStr): ?int
    {
        if (!$dateStr) {
            return null;
        }
        try {
            $date = Carbon::createFromFormat('Y-m', substr($dateStr, 0, 7));
            $age  = (int) $date->diffInYears(Carbon::now());
            return ($age < 18 || $age > 110) ? null : $age;
        } catch (\Throwable) {
            return null;
        }
    }
}
