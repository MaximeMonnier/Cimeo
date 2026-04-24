<?php

namespace App\Http\Controllers\ModuleCessions;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\ApiResponds;
use App\Models\BodaccScan;
use App\Repository\CessionsRepository;
use App\Services\NafService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class SyntheseController extends Controller
{
    use ApiResponds;

    private string $familleSql;
    private string $familleSqlJoin;

    public function __construct(private CessionsRepository $repository, NafService $nafService)
    {
        // Généré depuis config/naf.php — source de vérité partagée avec AnalyseSectorielleController
        $this->familleSql     = $nafService->buildFamilleSQL('code_naf', withDot: false);
        $this->familleSqlJoin = $nafService->buildFamilleSQL('bodacc_scan.code_naf', withDot: false);
    }

    /**
     * Page Inertia "Synthèse Marché".
     */
    public function index(Request $request): Response
    {
        $year = \in_array((int) $request->get('year', 2025), [2024, 2025])
            ? (int) $request->get('year', 2025)
            : 2025;

        return Inertia::render('ModuleCessions/Synthese', [
            'stats'       => $this->computeStats($year),
            'carte'       => $this->repository->getCarte(['year' => $year]),
            'acquereurs'  => $this->repository->getTopAcquereursByVolume($year, 10),
            'year'        => $year,
        ]);
    }

    /**
     * Données brutes de synthèse — utilisé par stats() et StatsController::page().
     */
    public function computeStats(int $year): array
    {
        return Cache::remember("module_cessions_synthese_{$year}", 3600, function () use ($year) {
            $prevYear = $year - 1;

            // ── 1. Cessions : 2 requêtes — WHERE scan_year = ? AND type_annonce = ? pour forcer bodacc_scan_year_type_idx ──
            // ⚠️ WHERE scan_year IN (?,?) → full scan (556k rows). WHERE scan_year = ? → index ref (81k rows).
            $cessionsTotal = (int) DB::selectOne("
                SELECT COUNT(*) AS cnt FROM bodacc_scan
                WHERE scan_year = ? AND type_annonce = 'cession_fonds'
                  AND sous_type NOT IN ('rectificatif', 'annulation')
            ", [$year])->cnt;

            $cessionsPrevYear = (int) DB::selectOne("
                SELECT COUNT(*) AS cnt FROM bodacc_scan
                WHERE scan_year = ? AND type_annonce = 'cession_fonds'
                  AND sous_type NOT IN ('rectificatif', 'annulation')
            ", [$prevYear])->cnt;

            // ── 2. Procédures : 2 requêtes → 1 agrégation — WHERE restreint pour garder les index ─────
            $proceduresRow = DB::selectOne("
                SELECT
                    SUM(YEAR(procedure_date) = ?) AS current_year,
                    SUM(YEAR(procedure_date) = ?) AS prev_year
                FROM companies
                WHERE deleted_at IS NULL AND is_target = 1
            ", [$year, $prevYear]);

            $proceduresTotal    = (int) ($proceduresRow->current_year ?? 0);
            $proceduresPrevYear = (int) ($proceduresRow->prev_year   ?? 0);

            // ── 3+4. Intersection + Valorisations ────────────────────────────────────────────────────────
            // La derived table (SELECT DISTINCT siren FROM bodacc_scan WHERE scan_year = ?) est
            // matérialisée une seule fois par MySQL (index scan_year utilisé), puis JOINée à companies.
            // Pas de sous-SELECT corrélé, pas de doublon (DISTINCT), pas de pluck en PHP.
            // COUNT(*) = intersection ; COUNT(cv.id) = nb valorisées ; SUM = totaux marché.
            $combined = DB::selectOne("
                SELECT
                    COUNT(*)              AS intersection_count,
                    SUM(cv.valuation_min)    AS valeur_min,
                    SUM(cv.valuation_median) AS valeur_median,
                    SUM(cv.valuation_max)    AS valeur_max,
                    COUNT(cv.id)          AS nb_valorisees
                FROM companies c
                INNER JOIN (
                    SELECT DISTINCT siren
                    FROM bodacc_scan
                    WHERE scan_year = ?
                      AND type_annonce = 'cession_fonds'
                      AND sous_type NOT IN ('rectificatif', 'annulation')
                      AND siren IS NOT NULL
                      AND siren != ''
                ) bs ON bs.siren = c.siren
                LEFT JOIN company_valuations cv ON cv.company_id = c.id
                WHERE c.deleted_at IS NULL
                  AND c.is_target = 1
            ", [$year]);

            $intersectionCount = (int) ($combined->intersection_count ?? 0);
            $valeurs           = $combined;

            $nbValorisees    = (int) ($valeurs->nb_valorisees ?? 0);
            $tauxCouverture  = $intersectionCount > 0
                ? round($nbValorisees / $intersectionCount * 100, 1)
                : 0.0;

            // ── 4c. Volume réel BODACC (prix_cession déclarés) ───────────────
            $volumeReel = DB::selectOne("
                SELECT
                    COUNT(*)                                     AS nb_avec_prix,
                    SUM(prix_cession)                            AS volume_total,
                    ROUND(AVG(prix_cession))                     AS prix_moyen,
                    SUM(CASE WHEN prix_cession < 100000   THEN 1 ELSE 0 END) AS tranche_inf_100k,
                    SUM(CASE WHEN prix_cession BETWEEN 100000 AND 499999 THEN 1 ELSE 0 END) AS tranche_100k_500k,
                    SUM(CASE WHEN prix_cession BETWEEN 500000 AND 1999999 THEN 1 ELSE 0 END) AS tranche_500k_2m,
                    SUM(CASE WHEN prix_cession >= 2000000 THEN 1 ELSE 0 END) AS tranche_sup_2m
                FROM bodacc_scan
                WHERE scan_year = ?
                  AND type_annonce = 'cession_fonds'
                  AND prix_cession > 0
            ", [$year]);

            // ── 4b. Top 5 secteurs par valeur médiane agrégée ─────────────────
            $valeurParSecteur = DB::table('bodacc_scan')
                ->join('companies', 'bodacc_scan.siren', '=', 'companies.siren')
                ->join('company_valuations', 'companies.id', '=', 'company_valuations.company_id')
                ->where('bodacc_scan.scan_year', $year)
                ->where('bodacc_scan.type_annonce', 'cession_fonds')
                ->whereNotIn('bodacc_scan.sous_type', ['rectificatif', 'annulation'])
                ->where('companies.is_target', true)
                ->selectRaw(
                    $this->familleSqlJoin . ' AS famille,
                    SUM(company_valuations.valuation_min)    AS valeur_min,
                    SUM(company_valuations.valuation_median) AS valeur_median,
                    SUM(company_valuations.valuation_max)    AS valeur_max,
                    COUNT(*)                                 AS nb_entreprises'
                )
                ->groupBy('famille')
                ->orderByDesc('valeur_median')
                ->limit(5)
                ->get()
                ->map(fn ($r) => [
                    'famille'       => $r->famille,
                    'valeur_min'    => (float) ($r->valeur_min    ?? 0),
                    'valeur_median' => (float) ($r->valeur_median ?? 0),
                    'valeur_max'    => (float) ($r->valeur_max    ?? 0),
                    'nb_entreprises'=> (int)   ($r->nb_entreprises ?? 0),
                ]);

            // ── 5. Top 10 secteurs par volume de cessions ────────────────────
            $topSecteurs = BodaccScan::where('scan_year', $year)
                ->where('type_annonce', 'cession_fonds')
                ->whereNotIn('sous_type', ['rectificatif', 'annulation'])
                ->selectRaw($this->familleSql . ' AS famille, COUNT(*) AS cnt')
                ->groupBy('famille')
                ->orderByDesc('cnt')
                ->limit(10)
                ->get()
                ->map(fn ($r) => [
                    'famille' => $r->famille,
                    'count'   => (int) $r->cnt,
                    'pct'     => $cessionsTotal > 0
                        ? round($r->cnt / $cessionsTotal * 100, 1)
                        : 0.0,
                ]);

            // ── 6. Évolutions vs année précédente ─────────────────────────────
            $evolutionCessions = $cessionsPrevYear > 0
                ? round(($cessionsTotal - $cessionsPrevYear) / $cessionsPrevYear * 100, 1)
                : null;

            $evolutionProcedures = $proceduresPrevYear > 0
                ? round(($proceduresTotal - $proceduresPrevYear) / $proceduresPrevYear * 100, 1)
                : null;

            return [
                'year'                  => $year,
                'cessions_total'        => $cessionsTotal,
                'cessions_prev_year'    => $cessionsPrevYear,
                'procedures_total'      => $proceduresTotal,
                'procedures_prev_year'  => $proceduresPrevYear,
                'intersection_count'    => $intersectionCount,
                'valeur_marche_min'     => (float) ($valeurs->valeur_min ?? 0),
                'valeur_marche_median'  => (float) ($valeurs->valeur_median ?? 0),
                'valeur_marche_max'     => (float) ($valeurs->valeur_max ?? 0),
                'nb_valorisees'         => $nbValorisees,
                'taux_couverture'       => $tauxCouverture,
                'volume_reel'           => (float) ($volumeReel->volume_total ?? 0),
                'volume_reel_nb'        => (int)   ($volumeReel->nb_avec_prix ?? 0),
                'prix_moyen_reel'       => (float) ($volumeReel->prix_moyen   ?? 0),
                'tranches_prix'         => [
                    'inf_100k'   => (int) ($volumeReel->tranche_inf_100k   ?? 0),
                    '100k_500k'  => (int) ($volumeReel->tranche_100k_500k  ?? 0),
                    '500k_2m'    => (int) ($volumeReel->tranche_500k_2m    ?? 0),
                    'sup_2m'     => (int) ($volumeReel->tranche_sup_2m     ?? 0),
                ],
                'disclaimer'            => "Basé sur {$nbValorisees} entreprises valorisées sur {$intersectionCount} détectées en intersection. Les cessions amiables non publiées ne sont pas incluses.",
                'valeur_par_secteur'    => $valeurParSecteur,
                'top_secteurs'          => $topSecteurs,
                'evolution_cessions'    => $evolutionCessions,
                'evolution_procedures'  => $evolutionProcedures,
            ];
        });
    }

    /**
     * KPIs de synthèse : cessions, procédures, intersection, valeur marché, top secteurs.
     *
     * GET /api/module-cessions/synthese?year=2025
     */
    public function stats(Request $request): JsonResponse
    {
        $year = in_array((int) $request->get('year', 2025), [2024, 2025])
            ? (int) $request->get('year', 2025)
            : 2025;

        return $this->apiSuccess($this->computeStats($year));
    }
}
