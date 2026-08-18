<?php

namespace App\Http\Controllers\ModuleCessions;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\ApiResponds;
use App\Http\Requests\CessionAnalyseRequest;
use App\Repository\CessionsRepository;
use App\Services\NafService;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Endpoints d'analyse sectorielle des cessions BODACC.
 * Supporte les années 2024 et 2025 via le paramètre ?year=.
 * Périmètre par défaut : sous_type NOT IN ('rectificatif', 'annulation').
 *
 * Les expressions SQL CASE WHEN sont générées dynamiquement par NafService::buildFamilleSQL()
 * depuis config/naf.php — source de vérité unique (encapsulé dans CessionsRepository).
 */
class AnalyseSectorielleController extends Controller
{
    use ApiResponds;

    public function __construct(
        private CessionsRepository $repository,
        private NafService $naf,
    ) {}

    /**
     * Page Inertia de l'analyse sectorielle — charge les 6 panels en une passe.
     *
     * GET /module-cessions/analyse-sectorielle
     */
    public function page(CessionAnalyseRequest $request): Response
    {
        $filters = $this->extractFilters($request);

        // Cache + calcul des 6 panels centralisés dans le repository (OPT-C1).
        // Le réchauffage hors requête est assuré par `cessions:warm-analyse` —
        // voir OPTIMISATION.md §14.
        $data = $this->repository->getAnalyseData($filters);

        return Inertia::render('ModuleCessions/AnalyseSectorielle', [
            'secteurs'       => ['data' => $data['secteurs']],
            'mensuel'        => ['data' => $data['mensuel']],
            'carte'          => ['data' => $data['carte']],
            'naf_codes'      => ['data' => $data['naf_codes']],
            'age_dirigeants' => $data['age_dirigeants'],
            'filters'        => $filters,
            // Familles RÉELLEMENT visées par le filtre — un slug parent (`tech_numerique`) en
            // désigne plusieurs depuis les éclatements, et plus aucune ligne ne le porte.
            //
            // ⚠️ Sans cette liste, la courbe mensuelle traçait `dataKey="tech_numerique"`, absent
            //    du pivot : elle s'affichait VIDE sous des chiffres pourtant justes. L'expansion
            //    reste côté serveur — le front continue de traiter les slugs comme opaques.
            'famille_slugs'  => $filters['famille']
                ? $this->naf->resolveFamilles([$filters['famille']])
                : [],
            // Années sélectionnables calculées côté serveur (0 = toutes) — évite une liste
            // figée côté React qui masquerait l'année courante alimentée par `bodacc:scan-year`.
            'available_years' => CessionsRepository::selectableYears(),
        ]);
    }

    /**
     * Top secteurs avec variation vs mois précédent.
     *
     * GET /api/module-cessions/analyse/secteurs
     * Params : perimetre (altares|large), date_min, date_max, departement
     */
    public function secteurs(CessionAnalyseRequest $request): JsonResponse
    {
        $result = $this->repository->getSecteurs($this->extractFilters($request));
        return $this->apiSuccess(['data' => $result]);
    }

    /**
     * Évolution mensuelle par famille.
     *
     * GET /api/module-cessions/analyse/mensuel
     * Params : perimetre, familles[] (optionnel)
     */
    public function mensuel(CessionAnalyseRequest $request): JsonResponse
    {
        $familles = $this->naf->resolveFamilles((array) $request->input('familles', []));
        $result   = $this->repository->getMensuel($this->extractFilters($request), $familles);
        return $this->apiSuccess(['data' => $result]);
    }

    /**
     * Données par département pour la carte de chaleur.
     *
     * GET /api/module-cessions/analyse/carte
     * Params : perimetre, famille (optionnel)
     */
    public function carte(CessionAnalyseRequest $request): JsonResponse
    {
        $filters            = $this->extractFilters($request);
        $filters['famille'] = $this->familleFiltre($request);
        $result = $this->repository->getCarte($filters);
        return $this->apiSuccess(['data' => $result]);
    }

    /**
     * Distribution par code NAF individuel (sous-classe 5 caractères).
     *
     * GET /api/module-cessions/analyse/naf-codes
     * Params : year, famille (optionnel), top (défaut 30)
     */
    public function nafCodes(CessionAnalyseRequest $request): JsonResponse
    {
        $filters          = $this->extractFilters($request);
        $filters['top']   = $request->get('top', 30);
        $result = $this->repository->getNafCodes($filters);
        return $this->apiSuccess(['data' => $result]);
    }

    // Private

    /**
     * Famille demandée, normalisée en slug — libellé courant ou historique accepté.
     *
     * ⚠️ Une valeur non résolue est CONSERVÉE : elle ne matchera aucun slug, donc l'écran rend
     *    0 résultat. Un `(string) null` retirait le filtre et affichait TOUT — l'inverse du
     *    contrat de `resolveFamille()`, et le contraire de ce que l'utilisateur a demandé.
     */
    private function familleFiltre(CessionAnalyseRequest $request): string
    {
        $demande = trim((string) $request->get('famille', ''));

        return $demande === '' ? '' : ($this->naf->resolveFamille($demande) ?? $demande);
    }

    /**
     * Extrait les filtres communs depuis le FormRequest vers un tableau typé.
     */
    private function extractFilters(CessionAnalyseRequest $request): array
    {
        // Délègue la normalisation au repository — source de vérité unique de la
        // forme canonique des filtres (donc de la clé de cache). Garantit que la
        // commande `cessions:warm-analyse` préchauffe exactement la clé lue ici.
        return $this->repository->normalizeAnalyseFilters([
            'year'         => $request->get('year', 0),
            'type_acte'    => $request->get('type_acte'),
            'famille'      => $this->familleFiltre($request),
            'departement'  => $request->get('departement'),
            'date_min'     => $request->get('date_min'),
            'date_max'     => $request->get('date_max'),
            'cession_type' => $request->get('cession_type'),
        ]);
    }
}
