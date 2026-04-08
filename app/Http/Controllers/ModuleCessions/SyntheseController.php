<?php

namespace App\Http\Controllers\ModuleCessions;

use App\Http\Controllers\Controller;
use App\Models\BodaccScan;
use App\Repository\CessionsRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class SyntheseController extends Controller
{
    public function __construct(private CessionsRepository $repository) {}
    // Même mapping secteur que AnalyseSectorielleController (bodacc_scan.code_naf)
    private const FAMILLE_SQL = "CASE
        WHEN code_naf IS NULL OR code_naf = ''        THEN 'Autres / Non classé'
        WHEN LEFT(code_naf, 2) IN ('55', '56')        THEN 'Restauration & CHR'
        WHEN LEFT(code_naf, 4) IN ('4711','4712','4721','4722','4723','4724','4725','4726','4727','4728','4729')
                                                      THEN 'Commerce alimentaire'
        WHEN LEFT(code_naf, 2) = '47'                 THEN 'Commerce non alimentaire'
        WHEN LEFT(code_naf, 2) IN ('81','95','96')    THEN 'Artisanat & Services'
        WHEN LEFT(code_naf, 2) IN ('41','42','43')    THEN 'BTP & Construction'
        WHEN LEFT(code_naf, 4) = '4773'
          OR LEFT(code_naf, 2) = '86'                 THEN 'Santé & Pharmacie'
        WHEN LEFT(code_naf, 2) IN ('49','52')         THEN 'Transport & Logistique'
        WHEN LEFT(code_naf, 2) = '68'                 THEN 'Immobilier'
        ELSE 'Autres / Non classé'
    END";

    // Version qualifiée pour les requêtes JOIN (évite l'ambiguïté sur code_naf)
    private const FAMILLE_SQL_JOIN = "CASE
        WHEN bodacc_scan.code_naf IS NULL OR bodacc_scan.code_naf = '' THEN 'Autres / Non classé'
        WHEN LEFT(bodacc_scan.code_naf, 2) IN ('55', '56')             THEN 'Restauration & CHR'
        WHEN LEFT(bodacc_scan.code_naf, 4) IN ('4711','4712','4721','4722','4723','4724','4725','4726','4727','4728','4729')
                                                                        THEN 'Commerce alimentaire'
        WHEN LEFT(bodacc_scan.code_naf, 2) = '47'                      THEN 'Commerce non alimentaire'
        WHEN LEFT(bodacc_scan.code_naf, 2) IN ('81','95','96')          THEN 'Artisanat & Services'
        WHEN LEFT(bodacc_scan.code_naf, 2) IN ('41','42','43')          THEN 'BTP & Construction'
        WHEN LEFT(bodacc_scan.code_naf, 4) = '4773'
          OR LEFT(bodacc_scan.code_naf, 2) = '86'                       THEN 'Santé & Pharmacie'
        WHEN LEFT(bodacc_scan.code_naf, 2) IN ('49','52')               THEN 'Transport & Logistique'
        WHEN LEFT(bodacc_scan.code_naf, 2) = '68'                       THEN 'Immobilier'
        ELSE 'Autres / Non classé'
    END";

    /**
     * Page Inertia "Synthèse Marché".
     */
    public function index(Request $request): Response
    {
        $year = \in_array((int) $request->get('year', 2025), [2024, 2025])
            ? (int) $request->get('year', 2025)
            : 2025;

        return Inertia::render('ModuleCessions/Synthese', [
            'stats' => $this->computeStats($year),
            'carte' => $this->repository->getCarte(['year' => $year]),
            'year'  => $year,
        ]);
    }

    /**
     * Données brutes de synthèse — utilisé par stats() et StatsController::page().
     */
    public function computeStats(int $year): array
    {
        return Cache::remember("module_cessions_synthese_{$year}", 3600, function () use ($year) {
            $prevYear = $year - 1;

            // ── 1. Cessions de fonds détectées (BODACC A) ────────────────────
            $cessionsTotal = BodaccScan::where('scan_year', $year)
                ->where('type_annonce', 'cession_fonds')
                ->whereNotIn('sous_type', ['rectificatif', 'annulation'])
                ->count();

            $cessionsPrevYear = BodaccScan::where('scan_year', $prevYear)
                ->where('type_annonce', 'cession_fonds')
                ->whereNotIn('sous_type', ['rectificatif', 'annulation'])
                ->count();

            // ── 2. Entreprises en procédure collective ────────────────────────
            $proceduresTotal = DB::table('companies')
                ->whereNull('deleted_at')
                ->where('is_target', true)
                ->whereYear('procedure_date', $year)
                ->count();

            $proceduresPrevYear = DB::table('companies')
                ->whereNull('deleted_at')
                ->where('is_target', true)
                ->whereYear('procedure_date', $prevYear)
                ->count();

            // ── 3. Intersection (SIREN dans cessions ET dans procédures) ─────
            $intersectionCount = DB::table('companies')
                ->whereNull('companies.deleted_at')
                ->where('companies.is_target', true)
                ->whereIn('companies.siren', function ($sub) use ($year) {
                    $sub->select('siren')
                        ->from('bodacc_scan')
                        ->where('scan_year', $year)
                        ->where('type_annonce', 'cession_fonds')
                        ->whereNotIn('sous_type', ['rectificatif', 'annulation'])
                        ->whereNotNull('siren')
                        ->where('siren', '!=', '');
                })
                ->count();

            // ── 4. Valeur de marché estimée (somme des valorisations) ─────────
            $valeurs = DB::table('companies')
                ->join('company_valuations', 'companies.id', '=', 'company_valuations.company_id')
                ->whereNull('companies.deleted_at')
                ->where('companies.is_target', true)
                ->whereIn('companies.siren', function ($sub) use ($year) {
                    $sub->select('siren')
                        ->from('bodacc_scan')
                        ->where('scan_year', $year)
                        ->where('type_annonce', 'cession_fonds')
                        ->whereNotIn('sous_type', ['rectificatif', 'annulation'])
                        ->whereNotNull('siren')
                        ->where('siren', '!=', '');
                })
                ->selectRaw('
                    SUM(company_valuations.valuation_min)    AS valeur_min,
                    SUM(company_valuations.valuation_median) AS valeur_median,
                    SUM(company_valuations.valuation_max)    AS valeur_max,
                    COUNT(*)                                 AS nb_valorisees
                ')
                ->first();

            $nbValorisees    = (int) ($valeurs->nb_valorisees ?? 0);
            $tauxCouverture  = $intersectionCount > 0
                ? round($nbValorisees / $intersectionCount * 100, 1)
                : 0.0;

            // ── 4b. Top 5 secteurs par valeur médiane agrégée ─────────────────
            $valeurParSecteur = DB::table('bodacc_scan')
                ->join('companies', 'bodacc_scan.siren', '=', 'companies.siren')
                ->join('company_valuations', 'companies.id', '=', 'company_valuations.company_id')
                ->where('bodacc_scan.scan_year', $year)
                ->where('bodacc_scan.type_annonce', 'cession_fonds')
                ->whereNotIn('bodacc_scan.sous_type', ['rectificatif', 'annulation'])
                ->where('companies.is_target', true)
                ->selectRaw(
                    self::FAMILLE_SQL_JOIN . ' AS famille,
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
                ->selectRaw(self::FAMILLE_SQL . ' AS famille, COUNT(*) AS cnt')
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

        return response()->json($this->computeStats($year));
    }
}
