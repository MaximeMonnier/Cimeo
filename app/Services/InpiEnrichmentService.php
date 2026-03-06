<?php

namespace App\Services;

use App\Exceptions\InpiAuthException;
use App\Models\Company;
use App\Models\CompanyOfficer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Service d'enrichissement via l'API INPI — Registre National des Entreprises (RNE).
 *
 * Source : https://registre-national-entreprises.inpi.fr
 * Auth   : JWT Bearer — POST /api/sso/login → token TTL 24h
 * Quota  : 10 000 appels/jour (API + IHM confondus)
 * Délai  : 300ms recommandé entre chaque requête
 *
 * Données disponibles avec ROLE_NIVEAU_1 :
 *   - Forme juridique, capital social, devise
 *   - Dirigeants (composition.pouvoirs[])
 *   - Nombre d'établissements ouverts et représentants actifs
 *   - Pièces jointes : bilans PDF (attachments)
 *
 * Ne modifie PAS les services existants (BodaccScanService, InseeService, etc.).
 * Opère directement sur la table bodacc_scan via DB::table().
 */
class InpiEnrichmentService
{
    protected const BASE_URL = 'https://registre-national-entreprises.inpi.fr';

    /** Cache key for the JWT token */
    protected const TOKEN_CACHE_KEY = 'inpi_jwt_token';

    /** TTL du cache token : 23h (le token dure 24h, on laisse 1h de marge) */
    protected const TOKEN_TTL_SECONDS = 82800;

    // =========================================================================
    // Authentification
    // =========================================================================

    /**
     * Retourne un token JWT valide, depuis le cache ou en se reconnectant.
     *
     * @throws InpiAuthException si les credentials sont incorrects ou si l'API est inaccessible
     */
    public function getToken(): string
    {
        return Cache::remember(self::TOKEN_CACHE_KEY, self::TOKEN_TTL_SECONDS, function () {
            $response = Http::timeout(15)
                ->post(self::BASE_URL . '/api/sso/login', [
                    'username' => config('services.inpi.username'),
                    'password' => config('services.inpi.password'),
                ]);

            if (!$response->successful()) {
                throw new InpiAuthException(
                    "Échec d'authentification INPI (HTTP {$response->status()}): {$response->body()}"
                );
            }

            $token = $response->json('token') ?? $response->body();

            if (empty($token)) {
                throw new InpiAuthException('INPI: token vide dans la réponse de login.');
            }

            return trim($token);
        });
    }

    // =========================================================================
    // Récupération des données
    // =========================================================================

    /**
     * Appelle GET /api/companies/{siren} et retourne le payload brut.
     *
     * Retourne null si l'entreprise est inconnue du RNE (404).
     * 1 retry automatique après 2s si erreur réseau (pas si 404/403).
     */
    public function getCompanyData(string $siren): ?array
    {
        $token = $this->getToken();

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            try {
                $response = Http::timeout(30)
                    ->withToken($token)
                    ->get(self::BASE_URL . "/api/companies/{$siren}");

                if ($response->status() === 404) {
                    return null;
                }

                if ($response->status() === 401) {
                    // Token expiré avant les 23h — invalider le cache et retenter une fois
                    Cache::forget(self::TOKEN_CACHE_KEY);
                    $token = $this->getToken();

                    if ($attempt >= 2) {
                        Log::warning("INPI: token expiré pour {$siren}, impossible de se reconnecter.");
                        return null;
                    }
                    continue;
                }

                if (!$response->successful()) {
                    Log::warning("INPI: réponse inattendue pour {$siren}", [
                        'status' => $response->status(),
                        'body'   => substr($response->body(), 0, 500),
                    ]);
                    return null;
                }

                $data = $response->json();

                if (empty($data)) {
                    Log::warning("INPI: réponse vide pour {$siren}");
                    return null;
                }

                return $data;

            } catch (\Throwable $e) {
                if ($attempt < 2 && $this->isNetworkError($e)) {
                    Log::warning("INPI: erreur réseau pour {$siren}, retry dans 2s", [
                        'error' => $e->getMessage(),
                    ]);
                    sleep(2);
                    continue;
                }

                Log::warning("INPI: getCompanyData échoué pour {$siren}", [
                    'error' => $e->getMessage(),
                ]);
                return null;
            }
        }

        return null;
    }

    /**
     * Appelle GET /api/companies/{siren}/attachments et vérifie la présence de bilans PDF.
     *
     * NE PAS accéder à bilansSaisis (403 avec ROLE_NIVEAU_1).
     */
    public function checkBilansPdf(string $siren): bool
    {
        $token = $this->getToken();

        try {
            $response = Http::timeout(30)
                ->withToken($token)
                ->get(self::BASE_URL . "/api/companies/{$siren}/attachments");

            if (!$response->successful()) {
                return false;
            }

            $data = $response->json();

            return count($data['bilans'] ?? []) > 0;

        } catch (\Throwable $e) {
            Log::warning("INPI: checkBilansPdf échoué pour {$siren}", [
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    // =========================================================================
    // Parsing
    // =========================================================================

    /**
     * Transforme le payload brut INPI en tableau normalisé.
     *
     * Utilise data_get() pour tous les accès imbriqués (évite les exceptions sur null).
     */
    public function parseCompanyData(array $raw): array
    {
        $parsed = [
            'capital_social'       => data_get($raw, 'formality.content.personneMorale.identite.description.montantCapital'),
            'devise_capital'       => data_get($raw, 'formality.content.personneMorale.identite.description.deviseCapital', 'EUR'),
            'forme_juridique_inpi' => data_get($raw, 'formality.formeJuridique'),
            'nb_etablissements'    => data_get($raw, 'nombreEtablissementsOuverts'),
            'nb_representants'     => data_get($raw, 'nombreRepresentantsActifs'),
            'nom_dirigeant'        => null,
            'fonction_dirigeant'   => null,
        ];

        // Dirigeant : chercher dans personneMorale d'abord, puis personnePhysique
        $pouvoirs = data_get($raw, 'formality.content.personneMorale.composition.pouvoirs', []);

        if (!empty($pouvoirs) && is_array($pouvoirs)) {
            foreach ($pouvoirs as $pouvoir) {
                $individu = data_get($pouvoir, 'individu');
                if ($individu === null) {
                    continue;
                }

                $nom     = data_get($pouvoir, 'individu.descriptionPersonne.nom');
                $prenoms = data_get($pouvoir, 'individu.descriptionPersonne.prenoms', []);
                $role    = data_get($pouvoir, 'roleEntreprise');

                if ($nom) {
                    $parts = array_filter(array_merge(
                        is_array($prenoms) ? $prenoms : [$prenoms],
                        [$nom]
                    ));
                    $parsed['nom_dirigeant']      = trim(implode(' ', $parts));
                    $parsed['fonction_dirigeant'] = $this->mapRoleCode((string) $role);
                    break;
                }
            }
        }

        // Fallback personnePhysique
        if ($parsed['nom_dirigeant'] === null) {
            $entrepreneur = data_get($raw, 'formality.content.personnePhysique.identite.entrepreneur.descriptionPersonne');
            if ($entrepreneur) {
                $nom     = data_get($entrepreneur, 'nom');
                $prenoms = data_get($entrepreneur, 'prenoms', []);
                if ($nom) {
                    $parts = array_filter(array_merge(
                        is_array($prenoms) ? $prenoms : [$prenoms],
                        [$nom]
                    ));
                    $parsed['nom_dirigeant']      = trim(implode(' ', $parts));
                    $parsed['fonction_dirigeant'] = 'Entrepreneur individuel';
                }
            }
        }

        // Forcer null si capital = 0 (certaines entreprises retournent 0 au lieu de null)
        if ($parsed['capital_social'] === 0) {
            $parsed['capital_social'] = null;
        }

        return $parsed;
    }

    /**
     * Convertit le code de rôle INPI en libellé lisible.
     */
    public function mapRoleCode(string $code): string
    {
        return match ($code) {
            '30'    => 'Président',
            '40'    => 'Directeur Général',
            '50'    => 'Gérant',
            '60'    => 'Administrateur',
            '66'    => 'Président du CA',
            '67'    => 'Gérant',
            default => 'Dirigeant',
        };
    }

    // =========================================================================
    // Orchestration principale
    // =========================================================================

    /**
     * Enrichit un SIREN depuis l'API INPI et met à jour bodacc_scan.
     *
     * Idempotent : ne re-enrichit pas si inpi_enriched_at IS NOT NULL (sauf $force = true).
     *
     * @return array{
     *   skipped: bool,
     *   not_found: bool,
     *   capital: bool,
     *   dirigeant: bool,
     *   bilans_pdf: bool,
     *   error: string|null
     * }
     */
    public function enrichSiren(string $siren, bool $force = false, bool $dryRun = false): array
    {
        $result = [
            'skipped'    => false,
            'not_found'  => false,
            'capital'    => false,
            'dirigeant'  => false,
            'bilans_pdf' => false,
            'error'      => null,
        ];

        // Vérification idempotence
        if (!$force) {
            $alreadyEnriched = DB::table('bodacc_scan')
                ->where('siren', $siren)
                ->whereNotNull('inpi_enriched_at')
                ->exists();

            if ($alreadyEnriched) {
                $result['skipped'] = true;
                return $result;
            }
        }

        try {
            // 1. Récupération données entreprise
            $raw = $this->getCompanyData($siren);

            if ($raw === null) {
                $result['not_found'] = true;
                // On marque quand même comme enrichi (avec null) pour ne pas re-tenter à chaque fois
                if (!$dryRun) {
                    DB::table('bodacc_scan')
                        ->where('siren', $siren)
                        ->update(['inpi_enriched_at' => now()]);
                }
                return $result;
            }

            // 2. Parsing
            $parsed = $this->parseCompanyData($raw);

            // 3. Vérification bilans PDF
            $parsed['inpi_has_bilans_pdf'] = $this->checkBilansPdf($siren);

            // 4. Résultats stats
            $result['capital']    = $parsed['capital_social'] !== null;
            $result['dirigeant']  = $parsed['nom_dirigeant'] !== null;
            $result['bilans_pdf'] = $parsed['inpi_has_bilans_pdf'];

            if ($dryRun) {
                return $result;
            }

            // 5. Upsert bodacc_scan
            DB::table('bodacc_scan')
                ->where('siren', $siren)
                ->update(array_merge($parsed, [
                    'inpi_raw'          => json_encode(data_get($raw, 'formality')),
                    'inpi_enriched_at'  => now(),
                ]));

        } catch (\Throwable $e) {
            $result['error'] = $e->getMessage();
            Log::error("INPI: enrichSiren échoué pour {$siren}", [
                'error' => $e->getMessage(),
            ]);
        }

        return $result;
    }

    // =========================================================================
    // Enrichissement table companies
    // =========================================================================

    /**
     * Enrichit une Company depuis l'API INPI et met à jour la table companies.
     *
     * - Met à jour `capital` si null (en euros)
     * - Met à jour `legal_form` si null
     * - Crée/met à jour un CompanyOfficer avec source='inpi' (dirigeant principal)
     * - Stocke les métadonnées INPI dans les nouvelles colonnes
     *
     * Idempotent : ignore si inpi_enriched_at IS NOT NULL (sauf $force = true).
     *
     * @return array{skipped: bool, not_found: bool, capital: bool, dirigeant: bool, bilans_pdf: bool, error: string|null}
     */
    public function enrichCompany(Company $company, bool $force = false, bool $dryRun = false): array
    {
        $result = [
            'skipped'    => false,
            'not_found'  => false,
            'capital'    => false,
            'dirigeant'  => false,
            'bilans_pdf' => false,
            'error'      => null,
        ];

        if (empty($company->siren) || strlen($company->siren) !== 9) {
            $result['error'] = 'SIREN invalide';
            return $result;
        }

        // Idempotence
        if (!$force && $company->inpi_enriched_at !== null) {
            $result['skipped'] = true;
            return $result;
        }

        try {
            $raw = $this->getCompanyData($company->siren);

            if ($raw === null) {
                $result['not_found'] = true;
                if (!$dryRun) {
                    $company->inpi_enriched_at = now();
                    $company->save();
                }
                return $result;
            }

            $parsed = $this->parseCompanyData($raw);
            $hasBilans = $this->checkBilansPdf($company->siren);

            $result['capital']    = $parsed['capital_social'] !== null;
            $result['dirigeant']  = $parsed['nom_dirigeant'] !== null;
            $result['bilans_pdf'] = $hasBilans;

            if ($dryRun) {
                return $result;
            }

            // --- Mise à jour company ---
            // Capital : ne remplace que si la colonne est vide (Pappers a priorité)
            if ($parsed['capital_social'] !== null && empty($company->capital)) {
                $company->capital = $parsed['capital_social'];
            }

            // Forme juridique : remplit la colonne INPI (code) + legal_form si vide
            $company->forme_juridique_inpi = $parsed['forme_juridique_inpi'];
            if (empty($company->legal_form) && !empty($parsed['forme_juridique_inpi'])) {
                $company->legal_form = $parsed['forme_juridique_inpi'];
            }

            $company->nb_etablissements  = $parsed['nb_etablissements'];
            $company->nb_representants   = $parsed['nb_representants'];
            $company->inpi_has_bilans_pdf = $hasBilans;
            $company->inpi_raw           = data_get($raw, 'formality');
            $company->inpi_enriched_at   = now();
            $company->save();

            // --- Dirigeant INPI ---
            if ($parsed['nom_dirigeant'] !== null) {
                CompanyOfficer::updateOrCreate(
                    [
                        'company_id' => $company->id,
                        'source'     => 'inpi',
                    ],
                    [
                        'name'      => $parsed['nom_dirigeant'],
                        'role'      => $parsed['fonction_dirigeant'] ?? 'Dirigeant',
                        'role_type' => 'executive',
                        'type'      => 'pp',
                        'is_active' => true,
                    ]
                );
            }

        } catch (\Throwable $e) {
            $result['error'] = $e->getMessage();
            Log::error("INPI: enrichCompany échoué pour {$company->siren}", [
                'error' => $e->getMessage(),
            ]);
        }

        return $result;
    }

    // =========================================================================
    // Helpers privés
    // =========================================================================

    protected function isNetworkError(\Throwable $e): bool
    {
        $message = strtolower($e->getMessage());

        return str_contains($message, 'could not resolve host')
            || str_contains($message, 'connection refused')
            || str_contains($message, 'connection timed out')
            || str_contains($message, 'network is unreachable')
            || str_contains($message, 'curl error 6')
            || str_contains($message, 'curl error 7')
            || str_contains($message, 'curl error 28');
    }
}
