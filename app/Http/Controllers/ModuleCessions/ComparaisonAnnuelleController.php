<?php

namespace App\Http\Controllers\ModuleCessions;

use App\Http\Controllers\Controller;
use App\Models\BodaccScan;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Comparaison annuelle des cessions BODACC — N vs N-1.
 *
 * Utilise le modèle BodaccScan (sans global scope) pour accéder
 * aux données de plusieurs années dans la table bodacc_scan.
 *
 * Référence Altares : 2025 = 31 700 | 2024 = 31 703
 */
class ComparaisonAnnuelleController extends Controller
{
    private const ALTARES_REF = [
        2025 => 31700,
        2024 => 31703,
    ];

    // ── SQL CASE WHEN : NAF → famille sectorielle (même mapping qu'AnalyseSectorielle) ──
    private const FAMILLE_CASE = "
        CASE
          WHEN code_naf REGEXP '^(45|46|47)' THEN 'Commerce'
          WHEN code_naf REGEXP '^(55|56)'    THEN 'Hôtellerie-Restauration'
          WHEN code_naf REGEXP '^(41|42|43)' THEN 'Construction-BTP'
          WHEN code_naf REGEXP '^(10|11|12|13|14|15|16|17|18|19|20|21|22|23|24|25|26|27|28|29|30|31|32|33)' THEN 'Industrie'
          WHEN code_naf REGEXP '^(62|63)'    THEN 'Tech-IT'
          WHEN code_naf REGEXP '^(69|70|71|72|73|74|75)' THEN 'Services pro.'
          WHEN code_naf REGEXP '^(85|86|87|88)' THEN 'Éducation-Santé'
          WHEN code_naf REGEXP '^(49|50|51|52|53)' THEN 'Transport-Logistique'
          ELSE 'Autres'
        END
    ";

    /**
     * KPIs de comparaison N vs N-1.
     *
     * GET /api/module-cessions/comparaison/kpis
     */
    public function kpis(): JsonResponse
    {
        $years = [2025, 2024];

        $rows = BodaccScan::whereIn('scan_year', $years)
            ->where('type_annonce', 'cession_fonds')
            ->selectRaw('scan_year, type_annonce, COUNT(*) as total')
            ->groupBy('scan_year', 'type_annonce')
            ->get()
            ->keyBy('scan_year');

        $data = [];
        foreach ($years as $year) {
            $row   = $rows->get($year);
            $total = (int) ($row?->total ?? 0);
            $ref   = self::ALTARES_REF[$year] ?? null;

            $data[$year] = [
                'year'        => $year,
                'total'       => $total,
                'altares_ref' => $ref,
                'ecart_pct'   => ($ref && $total > 0)
                    ? round(abs($total - $ref) / $ref * 100, 1)
                    : null,
                'is_partial'  => $this->isPartialYear($year),
            ];
        }

        // Évolution N-1 → N
        $n   = $data[2025]['total'];
        $n1  = $data[2024]['total'];
        $evo = ($n1 > 0) ? round(($n - $n1) / $n1 * 100, 1) : null;

        return response()->json([
            'years'      => $data,
            'evolution'  => $evo,
            'note_partiel' => $this->isPartialYear(2025) || $this->isPartialYear(2024)
                ? 'Une ou plusieurs années sont partiellement scannées — les totaux sont provisoires.'
                : null,
        ]);
    }

    /**
     * Évolution mensuelle N vs N-1.
     *
     * GET /api/module-cessions/comparaison/mensuel
     */
    public function mensuel(): JsonResponse
    {
        $years = [2024, 2025];

        $rows = BodaccScan::whereIn('scan_year', $years)
            ->where('type_annonce', 'cession_fonds')
            ->selectRaw("scan_year, DATE_FORMAT(date_publication, '%m') AS mois, COUNT(*) AS count")
            ->groupBy('scan_year', DB::raw("DATE_FORMAT(date_publication, '%m')"))
            ->orderBy('mois')
            ->get();

        // Pivote : { mois: '01', 2024: 123, 2025: 456 }[]
        $pivot = [];
        foreach ($rows as $row) {
            $m = $row->mois;
            if (!isset($pivot[$m])) {
                $pivot[$m] = ['mois' => $m, 2024 => 0, 2025 => 0];
            }
            $pivot[$m][(int) $row->scan_year] = (int) $row->count;
        }

        // Ajoute les mois manquants pour avoir une série complète
        for ($m = 1; $m <= 12; $m++) {
            $key = str_pad($m, 2, '0', STR_PAD_LEFT);
            if (!isset($pivot[$key])) {
                $pivot[$key] = ['mois' => $key, 2024 => 0, 2025 => 0];
            }
        }

        ksort($pivot);

        return response()->json(array_values($pivot));
    }

    /**
     * Comparaison sectorielle N vs N-1.
     *
     * GET /api/module-cessions/comparaison/secteurs
     */
    public function secteurs(): JsonResponse
    {
        $years = [2024, 2025];

        $rows = BodaccScan::whereIn('scan_year', $years)
            ->where('type_annonce', 'cession_fonds')
            ->selectRaw('scan_year, (' . self::FAMILLE_CASE . ') AS famille, COUNT(*) AS count')
            ->groupBy('scan_year', DB::raw('(' . self::FAMILLE_CASE . ')'))
            ->orderByDesc('count')
            ->get();

        // Pivote par famille
        $pivot = [];
        foreach ($rows as $row) {
            $f = $row->famille;
            if (!isset($pivot[$f])) {
                $pivot[$f] = ['famille' => $f, 2024 => 0, 2025 => 0];
            }
            $pivot[$f][(int) $row->scan_year] = (int) $row->count;
        }

        // Tri par total 2025 desc
        uasort($pivot, fn ($a, $b) => $b[2025] <=> $a[2025]);

        // Ajoute variation
        foreach ($pivot as &$row) {
            $row['variation'] = $row[2024] > 0
                ? round(($row[2025] - $row[2024]) / $row[2024] * 100, 1)
                : null;
        }
        unset($row);

        return response()->json(array_values($pivot));
    }

    // ── Helpers ──────────────────────────────────────────────────────────────────

    /**
     * Détermine si une année est partiellement scannée
     * (moins de 12 mois distincts en base).
     */
    private function isPartialYear(int $year): bool
    {
        $months = BodaccScan::where('scan_year', $year)
            ->where('type_annonce', 'cession_fonds')
            ->selectRaw("DATE_FORMAT(date_publication, '%Y-%m') AS ym")
            ->distinct()
            ->count();

        return $months < 12;
    }
}
