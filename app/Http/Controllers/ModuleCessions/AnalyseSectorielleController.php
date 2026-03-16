<?php

namespace App\Http\Controllers\ModuleCessions;

use App\Http\Controllers\Controller;
use App\Models\BodaccScan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Endpoints d'analyse sectorielle des cessions BODACC.
 * Supporte les années 2024 et 2025 via le paramètre ?year=.
 * Périmètre par défaut : sous_type NOT IN ('rectificatif', 'annulation').
 */
class AnalyseSectorielleController extends Controller
{
    // ── SQL CASE WHEN : NAF → famille (BODACC bodacc_scan.code_naf) ──────────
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

    // ── SQL CASE WHEN : NAF → famille (companies.naf_code format "47.11Z") ──
    // TODO: les codes commerce alimentaire (4711-4729) et Santé (4773) utilisent
    //       REPLACE pour supprimer le point séparateur. Affiner si besoin de précision.
    private const COMPANY_FAMILLE_SQL = "CASE
        WHEN naf_code IS NULL OR naf_code = ''        THEN 'Autres / Non classé'
        WHEN LEFT(naf_code, 2) IN ('55', '56')        THEN 'Restauration & CHR'
        WHEN LEFT(REPLACE(naf_code, '.', ''), 4) IN ('4711','4712','4721','4722','4723','4724','4725','4726','4727','4728','4729')
                                                      THEN 'Commerce alimentaire'
        WHEN LEFT(naf_code, 2) = '47'                 THEN 'Commerce non alimentaire'
        WHEN LEFT(naf_code, 2) IN ('81','95','96')    THEN 'Artisanat & Services'
        WHEN LEFT(naf_code, 2) IN ('41','42','43')    THEN 'BTP & Construction'
        WHEN LEFT(REPLACE(naf_code, '.', ''), 4) = '4773'
          OR LEFT(naf_code, 2) = '86'                 THEN 'Santé & Pharmacie'
        WHEN LEFT(naf_code, 2) IN ('49','52')         THEN 'Transport & Logistique'
        WHEN LEFT(naf_code, 2) = '68'                 THEN 'Immobilier'
        ELSE 'Autres / Non classé'
    END";

    // ── Filtre NAF primaire pour le lien /opportunites?naf_prefix= ────────────
    // TODO: les familles multi-préfixes (Artisanat, BTP, Transport) ne renvoient
    //       qu'un seul code — étendre à naf_prefixes[] si la page Opportunités le supporte.
    private const FAMILLE_TO_NAF_FILTER = [
        'Restauration & CHR'       => '55',
        'Commerce alimentaire'     => '47',
        'Commerce non alimentaire' => '47',
        'Artisanat & Services'     => '81',
        'BTP & Construction'       => '41',
        'Santé & Pharmacie'        => '86',
        'Transport & Logistique'   => '49',
        'Immobilier'               => '68',
        'Autres / Non classé'      => '',
    ];

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Top secteurs avec variation vs mois précédent.
     *
     * GET /api/module-cessions/analyse/secteurs
     * Params : perimetre (altares|large), date_min, date_max, departement
     */
    public function secteurs(Request $request): JsonResponse
    {
        $base = $this->baseQuery($request);

        $total = (clone $base)->count();
        if ($total === 0) {
            return response()->json([]);
        }

        // ── Agrégat principal ─────────────────────────────────────────────
        $rows = (clone $base)
            ->selectRaw(self::FAMILLE_SQL . " AS famille, COUNT(*) AS cnt,
                SUM(CASE WHEN inpi_enriched_at IS NOT NULL THEN 1 ELSE 0 END) AS inpi_cnt,
                ROUND(AVG(CASE WHEN capital_social > 0 THEN capital_social END)) AS capital_moyen")
            ->groupBy('famille')
            ->orderByDesc('cnt')
            ->get();

        // ── Top département par famille (sous-requête PHP) ─────────────────
        $deptByFamille = (clone $base)
            ->whereNotNull('code_postal')
            ->where('code_postal', '!=', '')
            ->selectRaw(self::FAMILLE_SQL . " AS famille, LEFT(code_postal,2) AS dept, COUNT(*) AS cnt")
            ->groupBy('famille', 'dept')
            ->orderByDesc('cnt')
            ->get()
            ->groupBy('famille')
            ->map(fn ($g) => $g->first()->dept);

        // ── Variation mensuelle (2 derniers mois avec données) ────────────
        $year = in_array((int) $request->get('year', 2025), [2024, 2025]) ? (int) $request->get('year', 2025) : 2025;
        $lastMonths = DB::table('bodacc_scan')->where('scan_year', $year)
            ->where('type_annonce', 'cession_fonds')
            ->whereNotNull('date_publication')
            ->selectRaw('YEAR(date_publication) AS annee, MONTH(date_publication) AS mois')
            ->groupBy('annee', 'mois')
            ->orderByDesc('annee')->orderByDesc('mois')
            ->limit(2)
            ->get()
            ->map(fn ($r) => (int) $r->mois)
            ->values();

        $variationMap = [];
        if ($lastMonths->count() === 2) {
            [$curMois, $prevMois] = [$lastMonths[0], $lastMonths[1]];

            $monthData = (clone $base)
                ->whereIn(DB::raw('MONTH(date_publication)'), [$curMois, $prevMois])
                ->selectRaw(self::FAMILLE_SQL . ' AS famille, MONTH(date_publication) AS mois, COUNT(*) AS cnt')
                ->groupBy('famille', 'mois')
                ->get()
                ->groupBy('famille');

            foreach ($monthData as $famille => $months) {
                $cur  = $months->firstWhere('mois', $curMois)?->cnt  ?? 0;
                $prev = $months->firstWhere('mois', $prevMois)?->cnt ?? 0;
                $variationMap[$famille] = $prev > 0
                    ? round(($cur - $prev) / $prev * 100, 1)
                    : null;
            }
        }

        // ── Données Module Reprise croisées par famille NAF ──────────────────
        $repriseData = DB::table('companies')
            ->leftJoin('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
            ->whereNull('companies.deleted_at')
            ->where('companies.is_target', true)
            ->selectRaw(self::COMPANY_FAMILLE_SQL . ' AS famille, COUNT(*) AS reprise_count, ROUND(AVG(opportunity_scores.score), 1) AS avg_score')
            ->groupBy('famille')
            ->get()
            ->keyBy('famille');

        $result = $rows->map(fn ($r) => [
            'famille'               => $r->famille,
            'count'                 => (int) $r->cnt,
            'pct'                   => round($r->cnt / $total * 100, 1),
            'top_departement'       => $deptByFamille[$r->famille] ?? null,
            'variation_mensuelle'   => $variationMap[$r->famille] ?? null,
            'inpi_pct'              => $r->cnt > 0 ? round((int) $r->inpi_cnt / $r->cnt * 100, 1) : 0.0,
            'capital_moyen'         => $r->capital_moyen !== null ? (int) $r->capital_moyen : null,
            'reprise_count'         => (int) ($repriseData[$r->famille]?->reprise_count ?? 0),
            'reprise_avg_score'     => isset($repriseData[$r->famille]?->avg_score)
                                        ? (float) $repriseData[$r->famille]->avg_score
                                        : null,
            'reprise_sector_filter' => self::FAMILLE_TO_NAF_FILTER[$r->famille] ?? '',
        ]);

        return response()->json($result);
    }

    /**
     * Évolution mensuelle par famille.
     *
     * GET /api/module-cessions/analyse/mensuel
     * Params : perimetre, familles[] (optionnel)
     */
    public function mensuel(Request $request): JsonResponse
    {
        $base = $this->baseQuery($request, withDept: false);

        $familles = (array) $request->input('familles', []);

        $query = (clone $base)
            ->selectRaw(self::FAMILLE_SQL . ' AS famille, MONTH(date_publication) AS mois, COUNT(*) AS cnt')
            ->whereNotNull('date_publication')
            ->groupBy('famille', 'mois')
            ->orderBy('mois')
            ->orderByDesc('cnt');

        $raw = $query->get();

        if (!empty($familles)) {
            $raw = $raw->filter(fn ($r) => in_array($r->famille, $familles, true))->values();
        }

        // Garantit les 12 mois (0 si absent) pour chaque famille
        $families = $raw->pluck('famille')->unique()->values();
        $byFamille = $raw->groupBy('famille');

        $result = [];
        foreach ($families as $fam) {
            $monthMap = $byFamille[$fam]?->keyBy('mois') ?? collect();
            for ($m = 1; $m <= 12; $m++) {
                $result[] = [
                    'famille' => $fam,
                    'mois'    => $m,
                    'count'   => (int) ($monthMap[$m]?->cnt ?? 0),
                ];
            }
        }

        return response()->json($result);
    }

    /**
     * Données par département pour la carte de chaleur.
     *
     * GET /api/module-cessions/analyse/carte
     * Params : perimetre, famille (optionnel)
     */
    public function carte(Request $request): JsonResponse
    {
        $base = $this->baseQuery($request, withDept: false);

        $familleFilter = $request->get('famille');
        if ($familleFilter) {
            $base->whereRaw(self::FAMILLE_SQL . ' = ?', [$familleFilter]);
        }

        // Count by department
        $counts = (clone $base)
            ->whereNotNull('code_postal')
            ->where('code_postal', '!=', '')
            ->selectRaw("LEFT(code_postal, 2) AS dept, COUNT(*) AS cnt")
            ->groupBy('dept')
            ->orderByDesc('cnt')
            ->pluck('cnt', 'dept');

        // Top famille per department
        $topFamilles = (clone $base)
            ->whereNotNull('code_postal')
            ->where('code_postal', '!=', '')
            ->selectRaw("LEFT(code_postal, 2) AS dept, " . self::FAMILLE_SQL . " AS famille, COUNT(*) AS cnt")
            ->groupBy('dept', 'famille')
            ->orderByDesc('cnt')
            ->get()
            ->groupBy('dept')
            ->map(fn ($g) => $g->first()->famille);

        $result = $counts->map(fn ($cnt, $dept) => [
            'departement'  => $dept,
            'count'        => (int) $cnt,
            'top_famille'  => $topFamilles[$dept] ?? null,
        ])->values();

        return response()->json($result);
    }

    // =========================================================================
    // Private
    // =========================================================================

    /**
     * Query de base restreinte à type_annonce = 'cession_fonds' + filtres communs.
     */
    private function baseQuery(Request $request, bool $withDept = true)
    {
        $year = in_array((int) $request->get('year', 2025), [2024, 2025]) ? (int) $request->get('year', 2025) : 2025;

        $query = BodaccScan::where('scan_year', $year)
            ->where('type_annonce', 'cession_fonds')
            ->whereNotIn('sous_type', ['rectificatif', 'annulation']);

        // Période
        if ($dateMin = $request->get('date_min')) {
            $query->where('date_publication', '>=', $dateMin . '-01');
        }
        if ($dateMax = $request->get('date_max')) {
            $query->where('date_publication', '<=', $dateMax . '-31');
        }

        // Type d'acte — filtre sur bodacc_raw->fields->acte (JSON stocké comme string imbriquée)
        // sous_type = 'annonce' pour tous les enregistrements normaux → inutilisable pour ce filtre
        $typeActe = $request->get('type_acte');
        $acteExpr = "JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.acte'))";
        if ($typeActe === 'apport') {
            // categorieVente contient "apport" (ex: "Apport d'un établissement", "Autre achat, apport…")
            $query->whereRaw("{$acteExpr} LIKE '%pport%'");
        } elseif ($typeActe === 'location_gerance') {
            // categorieVente contient "locataire" (ex: "Achat d'un fonds par le locataire-gérant")
            $query->whereRaw("{$acteExpr} LIKE '%locataire%'");
        } elseif ($typeActe === 'vente') {
            // Achats standards : ni apport ni locataire-gérant
            $query->whereRaw("{$acteExpr} NOT LIKE '%pport%'")
                  ->whereRaw("{$acteExpr} NOT LIKE '%locataire%'");
        }

        // Département (filtre optionnel)
        if ($withDept && ($dept = $request->get('departement'))) {
            $query->where('code_postal', 'LIKE', substr($dept, 0, 2) . '%');
        }

        return $query;
    }
}
