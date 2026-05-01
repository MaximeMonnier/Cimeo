<?php

namespace App\Http\Controllers\ModuleCessions;

use App\Http\Controllers\Controller;
use App\Repository\CessionsRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class CessionsDetailController extends Controller
{
    public function __construct(private CessionsRepository $repository) {}

    public function show(string $siren): Response
    {
        $rows = DB::table('bodacc_scan')
            ->where('siren', $siren)
            ->selectRaw("
                *,
                COALESCE(
                    NULLIF(TRIM(raison_sociale), ''),
                    JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.denomination')),
                    JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.nomprenom')),
                    JSON_UNQUOTE(JSON_EXTRACT(sirene_raw, '$.uniteLegale.periodesUniteLegale[0].denominationUniteLegale')),
                    JSON_UNQUOTE(JSON_EXTRACT(sirene_raw, '$.uniteLegale.periodesUniteLegale[0].nomUniteLegale'))
                ) AS raison_sociale_resolved,
                COALESCE(
                    NULLIF(TRIM(code_naf), ''),
                    JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.activiteprincipaleetablissement')),
                    JSON_UNQUOTE(JSON_EXTRACT(sirene_raw, '$.uniteLegale.periodesUniteLegale[0].activitePrincipaleUniteLegale'))
                ) AS code_naf_resolved,
                COALESCE(
                    NULLIF(TRIM(sous_type), ''),
                    JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.typeavis'))
                ) AS sous_type_resolved,
                COALESCE(
                    NULLIF(TRIM(tranche_effectif), ''),
                    JSON_UNQUOTE(JSON_EXTRACT(sirene_raw, '$.uniteLegale.trancheEffectifsUniteLegale'))
                ) AS tranche_effectif_resolved
            ")
            ->orderByDesc('date_publication')
            ->get();

        abort_if($rows->isEmpty(), 404);

        $rcsChanges = DB::table('rcs_changes_2025')
            ->where('siren', $siren)
            ->orderByDesc('date_changement')
            ->get(['type_changement', 'ancien_dirigeant', 'nouveau_dirigeant', 'date_changement', 'greffe']);

        $enriched = $this->repository->attachOpportunityData($rows);
        $primary  = $enriched->first();

        $annonces = $enriched->map(fn ($row) => [
            'scan_year'        => $row->scan_year,
            'type_annonce'     => $row->type_annonce,
            'cession_type'     => $row->cession_type,
            'sous_type'        => $row->sous_type_resolved ?? $row->sous_type,
            'date_publication' => $row->date_publication,
            'numero_annonce'   => $row->numero_annonce,
            'tribunal'         => $row->tribunal,
        ])->values();

        $signaux = $this->repository->getSignauxParSiren($siren, $primary->date_publication);

        $financialData = [];
        if ($primary->company_id) {
            $financialData = DB::table('financial_data')
                ->where('company_id', $primary->company_id)
                ->orderByDesc('fiscal_year')
                ->limit(3)
                ->get(['fiscal_year', 'revenue', 'profit', 'total_assets', 'equity', 'employees', 'source'])
                ->map(fn ($r) => [
                    'fiscal_year'  => $r->fiscal_year,
                    'revenue'      => $r->revenue,
                    'profit'       => $r->profit,
                    'total_assets' => $r->total_assets,
                    'equity'       => $r->equity,
                    'employees'    => $r->employees,
                    'source'       => $r->source,
                ])
                ->values()
                ->toArray();
        }

        return Inertia::render('ModuleCessions/CessionDetail', [
            'cession' => [
                'siren'               => $primary->siren,
                'raison_sociale'      => $primary->raison_sociale_resolved ?? $primary->raison_sociale,
                'type_annonce'        => $primary->type_annonce,
                'cession_type'        => $primary->cession_type,
                'sous_type'           => $primary->sous_type_resolved ?? $primary->sous_type,
                'date_signal'         => $primary->date_publication,
                'code_naf'            => $primary->code_naf_resolved ?? $primary->code_naf,
                'tranche_effectif'    => $primary->tranche_effectif_resolved ?? $primary->tranche_effectif,
                'code_postal'         => $primary->code_postal,
                'adresse_siege'       => $primary->adresse_siege,
                'forme_juridique'     => $primary->forme_juridique,
                'capital_social'      => $primary->capital_social,
                'nom_dirigeant'             => $primary->nom_dirigeant,
                'fonction_dirigeant'        => $primary->fonction_dirigeant,
                'date_naissance_dirigeant'  => $this->extractDateNaissance($primary->inpi_raw),
                'nb_etablissements'   => $primary->nb_etablissements,
                'inpi_has_bilans_pdf' => (bool) ($primary->inpi_has_bilans_pdf ?? false),
                'is_enriched'         => $primary->enriched_at !== null,
                'is_inpi_enriched'    => $primary->inpi_enriched_at !== null,
                'tribunal'            => $primary->tribunal,
                'numero_annonce'      => $primary->numero_annonce,
                'company_id'          => $primary->company_id,
                'opportunity_score'   => $primary->opportunity_score,
                'opportunity_level'   => $primary->opportunity_level,
                'source'              => $primary->source ?? 'bodacc',
                // Nouvelles données enrichies
                'prix_cession'            => $primary->prix_cession,
                'siren_acheteur'          => $primary->siren_acheteur,
                'nom_acheteur'            => $primary->nom_acheteur,
                'date_creation_entreprise' => $primary->date_creation_entreprise,
            ],
            'annonces'       => $annonces,
            'rcs_changes'    => $rcsChanges->values(),
            'signaux'        => $signaux,
            'financial_data' => $financialData,
        ]);
    }

    /**
     * Extrait la date de naissance du dirigeant principal depuis inpi_raw.
     * Format retourné : "YYYY-MM" ou "YYYY-MM-DD" selon les données INPI.
     */
    private function extractDateNaissance(?string $inpiRaw): ?string
    {
        if (!$inpiRaw) {
            return null;
        }

        $raw = json_decode($inpiRaw, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($raw)) {
            return null;
        }

        if (!isset($raw['content']) || !is_array($raw['content'])) {
            Log::warning('Structure inpi_raw inattendue pour extraction date de naissance', [
                'keys' => array_keys($raw),
            ]);
        }

        $content = isset($raw['content']) && is_array($raw['content']) ? $raw['content'] : $raw;

        // Cherche dans personneMorale (société)
        $pouvoirs = data_get($content, 'personneMorale.composition.pouvoirs', []);
        foreach ($pouvoirs as $pouvoir) {
            if (data_get($pouvoir, 'individu') === null) {
                continue;
            }
            $nom  = data_get($pouvoir, 'individu.descriptionPersonne.nom');
            $date = data_get($pouvoir, 'individu.descriptionPersonne.dateDeNaissance');
            if ($nom && $date) {
                return $date;
            }
        }

        // Fallback personnePhysique (entrepreneur individuel)
        return data_get($content, 'personnePhysique.identite.entrepreneur.descriptionPersonne.dateDeNaissance');
    }
}
