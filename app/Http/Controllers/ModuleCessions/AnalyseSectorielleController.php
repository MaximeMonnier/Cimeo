<?php

namespace App\Http\Controllers\ModuleCessions;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\ApiResponds;
use App\Http\Requests\CessionAnalyseRequest;
use App\Repository\CessionsRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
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

    public function __construct(private CessionsRepository $repository) {}

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Page Inertia de l'analyse sectorielle — charge les 7 panels en une passe.
     *
     * GET /module-cessions/analyse-sectorielle
     */
    public function page(CessionAnalyseRequest $request): Response
    {
        set_time_limit(0);

        $filters  = $this->extractFilters($request);
        $cacheKey = 'analyse_sectorielle.v3.' . md5(serialize($filters));

        // Panels rapides (<300ms chacun) — chargés immédiatement
        [$secteurs, $carte, $mensuel, $nafCodes, $age] = Cache::remember($cacheKey, 1800, function () use ($filters) {
            return [
                $this->repository->getSecteurs($filters),
                $this->repository->getCarte($filters),
                $this->repository->getMensuel($filters, []),
                $this->repository->getNafCodes(array_merge($filters, ['top' => 30])),
                $this->repository->getAgeDistribution($filters),
            ];
        });

        return Inertia::render('ModuleCessions/AnalyseSectorielle', [
            'secteurs'   => ['data' => $secteurs],
            'mensuel'    => ['data' => $mensuel],
            'carte'      => ['data' => $carte],
            'naf_codes'  => ['data' => $nafCodes],
            'age'        => ['data' => $age],
            'filters'    => $filters,
            // Panels lents (~3-5s) — defer : fetché automatiquement par le client Inertia v2 après
            // le rendu initial. Cache de 1800s côté repository — rapides sur les appels suivants.
            'acquereurs' => Inertia::defer(fn () => ['data' => $this->repository->getAcquereurs(array_merge($filters, ['top' => 20]))]),
            'signaux'    => Inertia::defer(fn () => $this->repository->getSignaux($filters)),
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
        $familles = (array) $request->input('familles', []);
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
        $filters           = $this->extractFilters($request);
        $filters['famille'] = $request->get('famille');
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

    /**
     * Distribution de l'âge des entreprises au moment de la cession.
     *
     * GET /api/module-cessions/analyse/age-distribution
     * Params : year (2024|2025), famille (optionnel)
     */
    public function ageDistribution(CessionAnalyseRequest $request): JsonResponse
    {
        $result = $this->repository->getAgeDistribution($this->extractFilters($request));
        return $this->apiSuccess(['data' => $result]);
    }

    /**
     * Signaux pré-cession.
     *
     * GET /api/module-cessions/analyse/signaux-precession
     * Params : year (2024|2025), famille (optionnel)
     */
    public function signauxPrecession(CessionAnalyseRequest $request): JsonResponse
    {
        // $result = ['stats' => [...], 'signaux_actifs' => [...]]
        // Les clés mergent directement — pas de wrapping 'data' pour préserver la structure frontend.
        $result = $this->repository->getSignaux($this->extractFilters($request));
        return $this->apiSuccess($result);
    }

    /**
     * Top acquéreurs actifs identifiés dans les annonces BODACC cession_fonds.
     *
     * GET /api/module-cessions/analyse/acquereurs
     * Params : year, famille (optionnel), top (défaut 20, max 50)
     */
    public function acquereurs(CessionAnalyseRequest $request): JsonResponse
    {
        $filters        = $this->extractFilters($request);
        $filters['top'] = $request->get('top', 20);
        $result = $this->repository->getAcquereurs($filters);
        return $this->apiSuccess(['data' => $result]);
    }

    // =========================================================================
    // Private
    // =========================================================================

    /**
     * Extrait les filtres communs depuis le FormRequest vers un tableau typé.
     */
    private function extractFilters(CessionAnalyseRequest $request): array
    {
        return [
            'year'         => in_array((int) $request->get('year', 2025), [2024, 2025])
                                 ? (int) $request->get('year', 2025) : 2025,
            'type_acte'    => $request->get('type_acte'),
            'famille'      => $request->get('famille', ''),
            'departement'  => $request->get('departement'),
            'date_min'     => $request->get('date_min'),
            'date_max'     => $request->get('date_max'),
            'cession_type' => in_array($request->get('cession_type'), ['judiciaire', 'amiable'], true)
                                 ? $request->get('cession_type')
                                 : null,
        ];
    }
}
