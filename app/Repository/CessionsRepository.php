<?php

namespace App\Repository;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CessionsRepository
{
    /**
     * Construit les deux sous-requêtes BODACC et RCS selon les filtres.
     * Retourne [bodaccQuery|null, rcsQuery|null].
     */
    public function buildFilteredQuery(Request $request): array
    {
        $year      = in_array((int) $request->get('scan_year', 2025), [2024, 2025])
            ? (int) $request->get('scan_year', 2025)
            : 2025;
        $types     = (array) $request->input('type_annonce', []);
        $sousTypes = (array) $request->input('sous_type', []);
        $search    = trim((string) $request->get('search', ''));
        if ($search !== '') {
            $search = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
        }
        $dateMin  = $request->get('date_min');
        $dateMax  = $request->get('date_max');
        $cp       = $request->get('code_postal');
        $naf      = $request->get('code_naf');
        $effectif = $request->get('tranche_effectif');
        $hasInpi  = filter_var($request->get('has_inpi', false), FILTER_VALIDATE_BOOLEAN);

        $hasRcsType    = in_array('rcs', $types, true);
        $hasBodacTypes = !empty(array_diff($types, ['rcs']));
        $typesFiltered = !empty($types);

        $includeBodacc = !$typesFiltered || $hasBodacTypes;
        $includeRcs    = $year === 2025 && (!$typesFiltered || $hasRcsType);

        if (!empty($cp) || !empty($naf) || !empty($effectif) || !empty($sousTypes) || $hasInpi) {
            $includeRcs = false;
        }

        $bodaccQuery = null;
        $rcsQuery    = null;

        // ─── BODACC query ──────────────────────────────────────────────────────
        if ($includeBodacc) {
            $bodaccQuery = DB::table('bodacc_scan')
                ->where('scan_year', $year)
                ->select([
                    'siren',
                    DB::raw("COALESCE(
                        NULLIF(TRIM(raison_sociale), ''),
                        JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.denomination')),
                        JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.nomprenom')),
                        JSON_UNQUOTE(JSON_EXTRACT(sirene_raw, '$.uniteLegale.periodesUniteLegale[0].denominationUniteLegale')),
                        JSON_UNQUOTE(JSON_EXTRACT(sirene_raw, '$.uniteLegale.periodesUniteLegale[0].nomUniteLegale'))
                    ) AS raison_sociale"),
                    DB::raw('type_annonce AS type_signal'),
                    DB::raw("COALESCE(
                        NULLIF(TRIM(sous_type), ''),
                        JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.typeavis'))
                    ) AS sous_type"),
                    DB::raw('date_publication AS date_signal'),
                    DB::raw("COALESCE(
                        NULLIF(TRIM(code_naf), ''),
                        JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.activiteprincipaleetablissement')),
                        JSON_UNQUOTE(JSON_EXTRACT(sirene_raw, '$.uniteLegale.periodesUniteLegale[0].activitePrincipaleUniteLegale'))
                    ) AS code_naf"),
                    DB::raw("COALESCE(
                        NULLIF(TRIM(tranche_effectif), ''),
                        JSON_UNQUOTE(JSON_EXTRACT(sirene_raw, '$.uniteLegale.trancheEffectifsUniteLegale'))
                    ) AS tranche_effectif"),
                    'code_postal',
                    'forme_juridique',
                    DB::raw('CASE WHEN enriched_at IS NOT NULL THEN 1 ELSE 0 END AS is_enriched'),
                    DB::raw("'BODACC' AS source"),
                    'capital_social',
                    'nom_dirigeant',
                    'fonction_dirigeant',
                    'nb_etablissements',
                    DB::raw('COALESCE(inpi_has_bilans_pdf, 0) AS inpi_has_bilans_pdf'),
                    DB::raw('CASE WHEN inpi_enriched_at IS NOT NULL THEN 1 ELSE 0 END AS is_inpi_enriched'),
                ]);

            if ($hasBodacTypes) {
                $bodaccQuery->whereIn('type_annonce', array_values(array_diff($types, ['rcs'])));
            }
            if (!empty($sousTypes)) {
                $bodaccQuery->whereIn('sous_type', $sousTypes);
            }
            if ($search !== '') {
                $bodaccQuery->where(function ($q) use ($search) {
                    $q->where('raison_sociale', 'LIKE', "%{$search}%")
                      ->orWhere('siren', 'LIKE', "%{$search}%");
                });
            }
            if ($dateMin) {
                $bodaccQuery->where('date_publication', '>=', $dateMin . '-01');
            }
            if ($dateMax) {
                $bodaccQuery->where('date_publication', '<=', Carbon::parse($dateMax . '-01')->endOfMonth()->toDateString());
            }
            if ($cp) {
                $bodaccQuery->where('code_postal', 'LIKE', substr($cp, 0, 2) . '%');
            }
            if ($naf) {
                $bodaccQuery->where('code_naf', 'LIKE', '%' . $naf . '%');
            }
            if ($effectif) {
                $bodaccQuery->where('tranche_effectif', $effectif);
            }
            if ($hasInpi) {
                $bodaccQuery->whereNotNull('inpi_enriched_at');
            }
        }

        // ─── RCS query (2025 uniquement) ────────────────────────────────────────
        if ($includeRcs) {
            $rcsQuery = DB::table('rcs_changes_2025')
                ->select([
                    'siren',
                    'raison_sociale',
                    DB::raw('type_changement AS type_signal'),
                    DB::raw('NULL AS sous_type'),
                    DB::raw('date_changement AS date_signal'),
                    DB::raw('NULL AS code_naf'),
                    DB::raw('NULL AS tranche_effectif'),
                    DB::raw('NULL AS code_postal'),
                    DB::raw('NULL AS forme_juridique'),
                    DB::raw('0 AS is_enriched'),
                    DB::raw("'DataInfogreffe' AS source"),
                    DB::raw('NULL AS capital_social'),
                    DB::raw('NULL AS nom_dirigeant'),
                    DB::raw('NULL AS fonction_dirigeant'),
                    DB::raw('NULL AS nb_etablissements'),
                    DB::raw('0 AS inpi_has_bilans_pdf'),
                    DB::raw('0 AS is_inpi_enriched'),
                ]);

            if ($search !== '') {
                $rcsQuery->where(function ($q) use ($search) {
                    $q->where('raison_sociale', 'LIKE', "%{$search}%")
                      ->orWhere('siren', 'LIKE', "%{$search}%");
                });
            }
            if ($dateMin) {
                $rcsQuery->where('date_changement', '>=', $dateMin . '-01');
            }
            if ($dateMax) {
                $rcsQuery->where('date_changement', '<=', Carbon::parse($dateMax . '-01')->endOfMonth()->toDateString());
            }
        }

        return [$bodaccQuery, $rcsQuery];
    }

    /**
     * Enrichit une collection de lignes avec les données d'opportunité M&A.
     * Une seule requête pour tous les SIRENs de la collection.
     */
    public function attachOpportunityData(Collection $rows): Collection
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
}
