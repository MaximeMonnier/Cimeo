<?php

namespace App\Services;

use App\Exceptions\InpiAuthException;
use App\Http\Integrations\Inpi\InpiConnector;
use App\Http\Integrations\Inpi\Requests\CheckBilansRequest;
use App\Http\Integrations\Inpi\Requests\GetCompanyRequest;
use App\Models\Company;
use App\Models\CompanyOfficer;
use App\Services\Traits\HandlesNetworkErrors;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Service d'enrichissement via l'API INPI — Registre National des Entreprises (RNE).
 *
 * Source : https://registre-national-entreprises.inpi.fr
 * Auth   : JWT Bearer géré par InpiConnector (token TTL 24h, cache 23h)
 * Quota  : 10 000 appels/jour (API + IHM confondus)
 * Délai  : 300ms recommandé entre chaque requête en batch
 *
 * Données disponibles avec ROLE_NIVEAU_1 :
 *   - Forme juridique, capital social, devise
 *   - Dirigeants (composition.pouvoirs[])
 *   - Nombre d'établissements ouverts et représentants actifs
 *   - Pièces jointes : bilans PDF (attachments)
 */
class InpiEnrichmentService
{
    use HandlesNetworkErrors;

    /** Délai entre requêtes en batch (ms) — quota 10k/jour = ~7/min en continu */
    protected const BATCH_RATE_DELAY_MS = 300;

    protected InpiConnector $connector;

    public function __construct()
    {
        $this->connector = new InpiConnector();
    }

    // =========================================================================
    // Délégation auth → InpiConnector
    // =========================================================================

    public function getToken(): string
    {
        return $this->connector->getToken();
    }

    // =========================================================================
    // Récupération des données
    // =========================================================================

    /**
     * Appelle GET /api/companies/{siren} via InpiConnector.
     *
     * Retourne null si l'entreprise est inconnue du RNE (404).
     * 1 retry automatique après 2s si erreur réseau.
     * Invalide le cache token et retente 1 fois sur 401.
     */
    public function getCompanyData(string $siren): ?array
    {
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            try {
                $response = $this->connector->send(new GetCompanyRequest($siren));

                if ($response->status() === 404) {
                    return null;
                }

                if ($response->status() === 401) {
                    // Token expiré avant les 23h prévus — invalider et retenter une fois
                    $this->connector->invalidateToken();

                    if ($attempt >= 2) {
                        throw new InpiAuthException("INPI: token expiré pour {$siren}, impossible de se reconnecter.");
                    }
                    continue;
                }

                if (!$response->successful()) {
                    // 5xx = erreur serveur temporaire — lever une exception pour NE PAS
                    // marquer le SIREN comme enrichi (il sera retenté au prochain cron)
                    throw new \RuntimeException(
                        "INPI: HTTP {$response->status()} pour {$siren} — " . substr($response->body(), 0, 300)
                    );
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
                throw $e;
            }
        }

        return null;
    }

    /**
     * Appelle GET /api/companies/{siren}/attachments via InpiConnector.
     * Vérifie la présence de bilans PDF.
     *
     * Note : /bilansSaisis retourne 403 avec ROLE_NIVEAU_1.
     */
    public function checkBilansPdf(string $siren): bool
    {
        try {
            $response = $this->connector->send(new CheckBilansRequest($siren));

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
     * Résout le nœud "content" quelle que soit la version de l'API INPI.
     *
     * Historique des structures connues :
     *   v3 : { content: { personneMorale: … } }
     *   v4 : { formality: { content: { personneMorale: … } }, nombreRepresentantsActifs: … }
     *
     * Si aucun chemin ne correspond, on loggue la structure racine pour détecter
     * rapidement un prochain changement d'API sans attendre des 0 silencieux.
     */
    private function extractContent(array $raw): ?array
    {
        // v4 — chemin actuel
        $content = data_get($raw, 'formality.content');
        if (is_array($content) && !empty($content)) {
            return $content;
        }

        // v3 — chemin historique
        $content = data_get($raw, 'content');
        if (is_array($content) && !empty($content)) {
            Log::warning('INPI: structure v3 détectée (content à la racine) — vérifier si l\'API a changé', [
                'root_keys' => array_keys($raw),
            ]);
            return $content;
        }

        Log::error('INPI: structure de réponse inconnue — aucun chemin vers content trouvé', [
            'root_keys' => array_keys($raw),
        ]);

        return null;
    }

    /**
     * Transforme le payload brut INPI en tableau normalisé.
     * Utilise data_get() pour tous les accès imbriqués (évite les exceptions sur null).
     */
    public function parseCompanyData(array $raw): array
    {
        $content = $this->extractContent($raw);

        $parsed = [
            'capital_social'           => data_get($content, 'personneMorale.identite.description.montantCapital'),
            'devise_capital'           => data_get($content, 'personneMorale.identite.description.deviseCapital', 'EUR'),
            'forme_juridique_inpi'     => data_get($content, 'natureCreation.formeJuridique'),
            // nb_* : v4 = racine, v3 = à l'intérieur de content selon la version
            'nb_etablissements'        => data_get($raw, 'nombreEtablissementsOuverts')
                                       ?? data_get($content, 'nombreEtablissementsOuverts'),
            'nb_representants'         => data_get($raw, 'nombreRepresentantsActifs')
                                       ?? data_get($content, 'nombreRepresentantsActifs'),
            'nom_dirigeant'            => null,
            'fonction_dirigeant'       => null,
            'date_naissance_dirigeant' => null,
        ];

        // Dirigeant : chercher dans personneMorale d'abord, puis personnePhysique
        $pouvoirs = data_get($content, 'personneMorale.composition.pouvoirs', []);

        if (!empty($pouvoirs) && is_array($pouvoirs)) {
            foreach ($pouvoirs as $pouvoir) {
                if (data_get($pouvoir, 'individu') === null) {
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
                    $parsed['nom_dirigeant']            = trim(implode(' ', $parts));
                    $parsed['fonction_dirigeant']       = $this->mapRoleCode((string) $role);
                    $parsed['date_naissance_dirigeant'] = data_get($pouvoir, 'individu.descriptionPersonne.dateDeNaissance') ?: null;
                    break;
                }
            }
        }

        // Fallback personnePhysique (entrepreneur individuel)
        if ($parsed['nom_dirigeant'] === null) {
            $entrepreneur = data_get($content, 'personnePhysique.identite.entrepreneur.descriptionPersonne');
            if ($entrepreneur) {
                $nom     = data_get($entrepreneur, 'nom');
                $prenoms = data_get($entrepreneur, 'prenoms', []);
                if ($nom) {
                    $parts = array_filter(array_merge(
                        is_array($prenoms) ? $prenoms : [$prenoms],
                        [$nom]
                    ));
                    $parsed['nom_dirigeant']            = trim(implode(' ', $parts));
                    $parsed['fonction_dirigeant']       = 'Entrepreneur individuel';
                    $parsed['date_naissance_dirigeant'] = data_get($entrepreneur, 'dateDeNaissance') ?: null;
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
     *
     * ⚠️ La table vit désormais dans `App\Support\RoleDirigeant` : elle était inaccessible sans
     * instancier ce service (qui construit un connecteur Saloon vers l'API INPI), alors que la
     * carte d'accueil n'en a besoin que pour un affichage. Méthode conservée — elle est appelée par
     * `parseCompanyData()` et son contrat (jamais `null`) est préservé.
     */
    public function mapRoleCode(string $code): string
    {
        return \App\Support\RoleDirigeant::fromCode($code);
    }

    // =========================================================================
    // Orchestration — table bodacc_scan
    // =========================================================================

    /**
     * Enrichit un SIREN depuis l'API INPI et met à jour bodacc_scan.
     * Idempotent : ne re-enrichit pas si inpi_enriched_at IS NOT NULL (sauf $force = true).
     *
     * @return array{skipped: bool, not_found: bool, capital: bool, dirigeant: bool, bilans_pdf: bool, error: string|null}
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
            $raw = $this->getCompanyData($siren);

            if ($raw === null) {
                $result['not_found'] = true;
                if (!$dryRun) {
                    DB::table('bodacc_scan')
                        ->where('siren', $siren)
                        ->update(['inpi_enriched_at' => now()]);
                }
                return $result;
            }

            $parsed                        = $this->parseCompanyData($raw);
            $parsed['inpi_has_bilans_pdf'] = $this->checkBilansPdf($siren);

            $result['capital']    = $parsed['capital_social'] !== null;
            $result['dirigeant']  = $parsed['nom_dirigeant'] !== null;
            $result['bilans_pdf'] = $parsed['inpi_has_bilans_pdf'];

            if ($dryRun) {
                return $result;
            }

            DB::table('bodacc_scan')
                ->where('siren', $siren)
                ->update(array_merge($parsed, [
                    'inpi_raw'         => json_encode($this->extractContent($raw)),
                    'inpi_enriched_at' => now(),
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
    // Orchestration — table companies
    // =========================================================================

    /**
     * Enrichit une Company depuis l'API INPI et met à jour la table companies.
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

            $parsed    = $this->parseCompanyData($raw);
            $hasBilans = $this->checkBilansPdf($company->siren);

            $result['capital']    = $parsed['capital_social'] !== null;
            $result['dirigeant']  = $parsed['nom_dirigeant'] !== null;
            $result['bilans_pdf'] = $hasBilans;

            if ($dryRun) {
                return $result;
            }

            // Capital : ne remplace que si la colonne est vide (Pappers a priorité)
            if ($parsed['capital_social'] !== null && empty($company->capital)) {
                $company->capital = $parsed['capital_social'];
            }

            // Forme juridique : code INPI + legal_form si vide
            $company->forme_juridique_inpi = $parsed['forme_juridique_inpi'];
            if (empty($company->legal_form) && !empty($parsed['forme_juridique_inpi'])) {
                $company->legal_form = $parsed['forme_juridique_inpi'];
            }

            $company->nb_etablissements   = $parsed['nb_etablissements'];
            $company->nb_representants    = $parsed['nb_representants'];
            $company->inpi_has_bilans_pdf = $hasBilans;
            $company->inpi_raw            = $this->extractContent($raw);
            $company->inpi_enriched_at    = now();
            $company->save();

            // Dirigeant INPI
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

    /**
     * Enrichit plusieurs entreprises en batch avec rate limiting et reconnexion BDD.
     *
     * @param  iterable<Company>  $companies
     * @return array{total: int, success: int, failed: int, skipped: int}
     */
    public function enrichCompanies(iterable $companies, bool $force = false): array
    {
        $stats   = ['total' => 0, 'success' => 0, 'failed' => 0, 'skipped' => 0];
        $counter = 0;

        foreach ($companies as $company) {
            // Reconnexion BDD toutes les 100 entrées
            if ($counter > 0 && $counter % 100 === 0) {
                DB::reconnect();
            }

            $stats['total']++;
            $counter++;

            $result = $this->enrichCompany($company, $force);

            if ($result['skipped']) {
                $stats['skipped']++;
            } elseif ($result['error'] !== null || $result['not_found']) {
                $stats['failed']++;
            } else {
                $stats['success']++;
            }

            // Rate limiting : 300ms entre chaque appel (quota 10k/jour)
            usleep(self::BATCH_RATE_DELAY_MS * 1000);
        }

        return $stats;
    }
}
