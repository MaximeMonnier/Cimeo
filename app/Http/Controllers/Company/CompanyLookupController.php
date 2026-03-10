<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Jobs\SyncCompanyJob;
use App\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

class CompanyLookupController extends Controller
{
    /**
     * Recherche une entreprise par SIREN (9 chiffres) ou nom (2-60 caractères).
     *
     * GET /api/lookup?q={query}
     */
    public function search(Request $request): JsonResponse
    {
        // Validation stricte de l'input
        $validated = $request->validate([
            'q' => [
                'required',
                'string',
                'min:2',
                'max:60',
                // SIREN (9 chiffres) OU nom (lettres, chiffres, espaces, tirets, apostrophes, points, &)
                'regex:/^(\d{9}|\d{14}|[a-zA-ZÀ-ÿ0-9\s\-\'\.&]{2,60})$/',
            ],
        ], [
            'q.required' => 'Veuillez saisir un SIREN ou un nom.',
            'q.regex'    => 'Format invalide. Saisissez un SIREN (9 chiffres) ou un nom d\'entreprise.',
            'q.min'      => 'La recherche doit contenir au moins 2 caractères.',
            'q.max'      => 'La recherche ne peut pas dépasser 60 caractères.',
        ]);

        // Rate limiting : 30 recherches / minute par IP
        $key = 'lookup:' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 30)) {
            $seconds = RateLimiter::availableIn($key);
            return response()->json([
                'error' => "Trop de recherches. Réessayez dans {$seconds} secondes.",
            ], 429);
        }
        RateLimiter::hit($key, 60);

        $query = trim($validated['q']);

        // Détection automatique du type de recherche
        if (preg_match('/^\d{14}$/', $query)) {
            // SIRET → extraire le SIREN (9 premiers chiffres)
            $query = substr($query, 0, 9);
        }

        if (preg_match('/^\d{9}$/', $query)) {
            return $this->searchBySiren($query);
        }

        return $this->searchByName($query);
    }

    /**
     * Sauvegarde une entreprise trouvée via SIRENE dans la base locale.
     *
     * POST /api/lookup/add
     */
    public function add(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'siren' => ['required', 'string', 'regex:/^\d{9}$/'],
        ], [
            'siren.required' => 'Le SIREN est obligatoire.',
            'siren.regex'    => 'Le SIREN doit contenir exactement 9 chiffres.',
        ]);

        // Rate limiting : 10 ajouts / minute par IP
        $key = 'lookup_add:' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $seconds = RateLimiter::availableIn($key);
            return response()->json([
                'error' => "Trop de requêtes. Réessayez dans {$seconds} secondes.",
            ], 429);
        }
        RateLimiter::hit($key, 60);

        $siren = $validated['siren'];

        // Vérifier si déjà en base
        $existing = Company::where('siren', $siren)->first();
        if ($existing) {
            return response()->json([
                'already_exists' => true,
                'company'        => $this->formatCompany($existing),
            ]);
        }

        // Synchronisation depuis SIRENE + BODACC (job asynchrone)
        SyncCompanyJob::dispatch($siren);

        return response()->json([
            'queued'  => true,
            'message' => 'Entreprise ajoutée au suivi. Elle sera disponible dans quelques instants.',
            'siren'   => $siren,
        ]);
    }

    // -------------------------------------------------------------------------

    private function searchBySiren(string $siren): JsonResponse
    {
        // 1. Chercher dans la BDD locale
        $company = Company::where('siren', $siren)
            ->with(['opportunityScore:id,company_id,score,level,confidence', 'valuation:id,company_id,valuation_median,confidence'])
            ->first();

        if ($company) {
            return response()->json([
                'type'    => 'siren',
                'source'  => 'local',
                'results' => [$this->formatCompany($company)],
            ]);
        }

        // 2. Appel Annuaire Entreprises (API publique, sans clé)
        $apiData = $this->fetchFromAnnuaire($siren);

        if ($apiData) {
            return response()->json([
                'type'    => 'siren',
                'source'  => 'annuaire',
                'results' => [$apiData],
            ]);
        }

        return response()->json([
            'type'     => 'siren',
            'source'   => 'not_found',
            'results'  => [],
            'message'  => "Aucune entreprise trouvée pour le SIREN {$siren}.",
        ]);
    }

    private function searchByName(string $name): JsonResponse
    {
        $companies = Company::where('name', 'LIKE', "%{$name}%")
            ->with(['opportunityScore:id,company_id,score,level'])
            ->orderByDesc('is_target')
            ->limit(8)
            ->get();

        return response()->json([
            'type'    => 'name',
            'source'  => 'local',
            'results' => $companies->map(fn($c) => $this->formatCompany($c))->values(),
        ]);
    }

    private function fetchFromAnnuaire(string $siren): ?array
    {
        try {
            $response = Http::timeout(5)
                ->get("https://entreprise.data.gouv.fr/api/sirene/v3/unites_legales/{$siren}");

            if (! $response->successful()) {
                return null;
            }

            $data     = $response->json();
            $unite    = $data['unite_legale'] ?? null;
            if (! $unite) return null;

            $periodes  = $unite['periodesUniteLegale'] ?? [];
            $lastPeriod = $periodes[0] ?? [];

            return [
                'siren'         => $siren,
                'name'          => $unite['denominationUniteLegale']
                    ?? ($unite['prenom1UniteLegale'] . ' ' . $unite['nomUniteLegale'])
                    ?? 'Nom inconnu',
                'naf_code'      => $lastPeriod['activitePrincipaleUniteLegale'] ?? null,
                'city'          => null,
                'health_status' => 'unknown',
                'is_target'     => false,
                'source'        => 'annuaire',
                'in_db'         => false,
                'effectifs'     => null,
                'opportunity_score' => null,
                'valuation'     => null,
            ];
        } catch (\Exception) {
            return null;
        }
    }

    private function formatCompany(Company $company): array
    {
        return [
            'id'            => $company->id,
            'siren'         => $company->siren,
            'name'          => $company->name,
            'city'          => $company->city,
            'naf_code'      => $company->naf_code,
            'ape_label'     => $company->ape_label,
            'health_status' => $company->health_status,
            'is_target'     => $company->is_target,
            'effectifs'     => $company->effectifs,
            'source'        => $company->source ?? 'bodacc',
            'in_db'         => true,
            'opportunity_score' => $company->opportunityScore ? [
                'score'      => $company->opportunityScore->score,
                'level'      => $company->opportunityScore->level,
                'confidence' => $company->opportunityScore->confidence,
            ] : null,
            'valuation' => $company->valuation ? [
                'valuation_median' => $company->valuation->valuation_median,
                'confidence'       => $company->valuation->confidence,
            ] : null,
        ];
    }
}
