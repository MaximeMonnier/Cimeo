<?php

namespace App\Http\Controllers\Company;

use App\Domaines\Commun\AppelsExternes\Annuaire\ChercherEntreprises;
use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;
use App\Domaines\Identite\Portes\AjouterEntreprise;
use App\Http\Controllers\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Support\TrancheEffectif;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

class CompanyLookupController extends Controller
{
    use ApiResponds;

    public function __construct(private readonly Porte $porte) {}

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
            'q.regex' => 'Format invalide. Saisissez un SIREN (9 chiffres) ou un nom d\'entreprise.',
            'q.min' => 'La recherche doit contenir au moins 2 caractères.',
            'q.max' => 'La recherche ne peut pas dépasser 60 caractères.',
        ]);

        // Rate limiting : 30 recherches / minute par IP
        $key = 'lookup:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 30)) {
            $seconds = RateLimiter::availableIn($key);

            return $this->apiError("Trop de recherches. Réessayez dans {$seconds} secondes.", 429);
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
     * Ajoute au suivi une entreprise, lue à l'INSEE et créée si absente, par la porte du domaine
     * de l'identité (ADR-013).
     *
     * POST /api/lookup/add
     */
    public function add(Request $request, AjouterEntreprise $ajouter): JsonResponse
    {
        $validated = $request->validate([
            'siren' => ['required', 'string', 'regex:/^\d{9}$/'],
        ], [
            'siren.required' => 'Le SIREN est obligatoire.',
            'siren.regex' => 'Le SIREN doit contenir exactement 9 chiffres.',
        ]);

        // Rate limiting : 10 ajouts / minute par IP
        $key = 'lookup_add:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $seconds = RateLimiter::availableIn($key);

            return $this->apiError("Trop de requêtes. Réessayez dans {$seconds} secondes.", 429);
        }
        RateLimiter::hit($key, 60);

        $siren = $validated['siren'];
        $dejaSuivie = Company::where('siren', $siren)->exists();

        try {
            $company = $ajouter->ajouter($siren);
        } catch (EchecAppelExterne $echec) {
            Log::error('Ajout au suivi : l\'INSEE ne répond pas', [
                'siren' => $siren,
                'statut' => $echec->statut,
                'motif' => $echec->motif,
            ]);

            return $this->apiError('L\'INSEE ne répond pas, réessayez plus tard.', 503);
        }

        if ($company === null) {
            return $this->apiError('SIREN inconnu de l\'INSEE.', 404);
        }

        return $this->apiSuccess([
            'already_exists' => $dejaSuivie,
            'queued' => false,
            'in_db' => true,
            'siren' => $siren,
            'company' => $this->formatCompany($company),
        ], 'Entreprise ajoutée au suivi.');
    }

    private function searchBySiren(string $siren): JsonResponse
    {
        // 1. Chercher dans la BDD locale
        $company = Company::where('siren', $siren)
            ->with(['opportunityScore:id,company_id,score,level,confidence', 'valuation:id,company_id,valuation_median,confidence'])
            ->first();

        if ($company) {
            return $this->apiSuccess([
                'type' => 'siren',
                'source' => 'local',
                'results' => [$this->formatCompany($company)],
            ]);
        }

        // 2. Appel Annuaire Entreprises (API publique, sans clé)
        try {
            $apiData = $this->fetchFromAnnuaire($siren);
        } catch (EchecAppelExterne $echec) {
            Log::error('Recherche par SIREN : la recherche d\'entreprises ne répond pas', ['siren' => $siren, 'statut' => $echec->statut, 'motif' => $echec->motif]);

            return $this->apiError(ChercherEntreprises::MESSAGE_PANNE, 503);
        }

        if ($apiData) {
            return $this->apiSuccess([
                'type' => 'siren',
                'source' => 'annuaire',
                'results' => [$apiData],
            ]);
        }

        return $this->apiSuccess([
            'type' => 'siren',
            'source' => 'not_found',
            'results' => [],
        ], "Aucune entreprise trouvée pour le SIREN {$siren}.");
    }

    private function searchByName(string $name): JsonResponse
    {
        $companies = Company::where('name', 'LIKE', "%{$name}%")
            ->with(['opportunityScore:id,company_id,score,level'])
            ->orderByDesc('is_target')
            ->limit(8)
            ->get();

        return $this->apiSuccess([
            'type' => 'name',
            'source' => 'local',
            'results' => $companies->map(fn ($c) => $this->formatCompany($c))->values(),
        ]);
    }

    /**
     * @return array<string, mixed>|null
     *
     * @throws EchecAppelExterne panne de la recherche d'entreprises
     */
    private function fetchFromAnnuaire(string $siren): ?array
    {
        try {
            $r = ChercherEntreprises::resultats($this->porte, $siren, 1)[0] ?? null;
        } catch (EchecAppelExterne $echec) {
            EchecAppelExterne::arreterSurPanne($echec);

            return null;
        }

        if ($r === null) {
            return null;
        }

        $siege = $r['siege'] ?? [];

        return [
            'siren' => $siren,
            'name' => $r['nom_complet'] ?? $r['nom_raison_sociale'] ?? 'Nom inconnu',
            'naf_code' => $siege['activite_principale'] ?? $r['activite_principale'] ?? null,
            'city' => $siege['libelle_commune'] ?? null,
            'health_status' => ($r['etat_administratif'] ?? null) === 'A' ? 'healthy' : 'unknown',
            'is_target' => false,
            'source' => 'annuaire',
            'in_db' => false,
            'effectifs' => self::effectifs($r['tranche_effectif_salarie'] ?? null),
            'opportunity_score' => null,
            'valuation' => null,
        ];
    }

    /** L'effectif approché d'une tranche, comme celui des entreprises suivies ; null pour un code inconnu. */
    private static function effectifs(?string $tranche): ?int
    {
        return TrancheEffectif::label($tranche) === null ? null : TrancheEffectif::approxHeadcount($tranche);
    }

    private function formatCompany(Company $company): array
    {
        return [
            'id' => $company->id,
            'siren' => $company->siren,
            'name' => $company->name,
            'city' => $company->city,
            'naf_code' => $company->naf_code,
            'ape_label' => $company->ape_label,
            'health_status' => $company->health_status,
            'is_target' => $company->is_target,
            'effectifs' => $company->effectifs,
            'source' => $company->source ?? 'bodacc',
            'in_db' => true,
            'opportunity_score' => $company->opportunityScore ? [
                'score' => $company->opportunityScore->score,
                'level' => $company->opportunityScore->level,
                'confidence' => $company->opportunityScore->confidence,
            ] : null,
            'valuation' => $company->valuation ? [
                'valuation_median' => $company->valuation->valuation_median,
                'confidence' => $company->valuation->confidence,
            ] : null,
        ];
    }
}
