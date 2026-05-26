<?php

namespace App\Services;

use App\Http\Integrations\AnnuaireEntreprises\AnnuaireEntreprisesConnector;
use App\Http\Integrations\AnnuaireEntreprises\Requests\SearchByNameRequest;
use Illuminate\Support\Facades\Log;

/**
 * Résout un SIREN à partir d'un nom d'entreprise + commune/département.
 * Utilisé pour lier les annonces de cession (Transentreprise, JAL…) aux entreprises en base.
 *
 * Retourne un score de confiance 0–100 :
 *   ≥ 70 → SIREN accepté pour liaison
 *   < 70 → SIREN conservé dans listings mais sans liaison companies
 */
class SirenResolverService
{
    private const ACCEPTANCE_THRESHOLD = 70;

    private AnnuaireEntreprisesConnector $connector;

    public function __construct()
    {
        $this->connector = new AnnuaireEntreprisesConnector();
    }

    /**
     * Tente de résoudre un SIREN depuis un nom d'activité et une commune.
     *
     * @return array{siren: string, confidence: int, name: string, commune: string}|null
     */
    public function resolve(string $nom, ?string $commune, ?string $departement = null): ?array
    {
        $nom = trim($nom);
        if (empty($nom)) {
            return null;
        }

        $dept = $this->normalizeDepartement($departement, $commune);

        try {
            usleep(300_000); // respect rate limit 300ms Annuaire Entreprises

            $request = new SearchByNameRequest($nom, $dept);
            $request->config()->merge(['timeout' => 8]);
            $response = $this->connector->send($request);

            if (! $response->successful()) {
                return null;
            }

            $results = $response->json('results') ?? [];

            if (empty($results)) {
                return null;
            }

            $best = $this->pickBestMatch($results, $nom, $commune);

            if ($best === null || $best['confidence'] < self::ACCEPTANCE_THRESHOLD) {
                return null;
            }

            return $best;

        } catch (\Throwable $e) {
            Log::warning('SirenResolverService: échec résolution', [
                'nom'       => $nom,
                'commune'   => $commune,
                'error'     => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Identique à resolve() mais retourne le résultat même sous le seuil d'acceptation,
     * utile pour les analyses de qualité et le dry-run.
     *
     * @return array{siren: string, confidence: int, name: string, commune: string}|null
     */
    public function resolveWithScore(string $nom, ?string $commune, ?string $departement = null): ?array
    {
        $nom = trim($nom);
        if (empty($nom)) {
            return null;
        }

        $dept = $this->normalizeDepartement($departement, $commune);

        try {
            usleep(300_000);

            $request = new SearchByNameRequest($nom, $dept);
            $request->config()->merge(['timeout' => 8]);
            $response = $this->connector->send($request);

            if (! $response->successful()) {
                return null;
            }

            $results = $response->json('results') ?? [];

            if (empty($results)) {
                return null;
            }

            return $this->pickBestMatch($results, $nom, $commune);

        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Sélectionne le meilleur résultat parmi les candidats retournés par l'API.
     *
     * @return array{siren: string, confidence: int, name: string, commune: string}|null
     */
    private function pickBestMatch(array $results, string $queriedNom, ?string $queriedCommune): ?array
    {
        $best       = null;
        $bestScore  = -1;

        foreach ($results as $result) {
            $siren = $result['siren'] ?? null;
            if (! $siren || strlen($siren) !== 9) {
                continue;
            }

            $resultNom    = $result['nom_raison_sociale'] ?? $result['nom_complet'] ?? '';
            $resultVille  = $result['siege']['libelle_commune'] ?? '';
            $etat         = $result['etat_administratif'] ?? 'A';

            $score = $this->computeConfidence($queriedNom, $queriedCommune, $resultNom, $resultVille, $etat);

            if ($score > $bestScore) {
                $bestScore = $score;
                $best      = [
                    'siren'      => $siren,
                    'confidence' => $score,
                    'name'       => $resultNom,
                    'commune'    => $resultVille,
                ];
            }
        }

        return $best;
    }

    /**
     * Calcule un score de confiance 0–100 entre la requête et un résultat API.
     *
     * Points attribués :
     *   Nom (60 pts max) — similarité textuelle normalisée
     *   Commune (30 pts max) — correspondance géographique
     *   Statut actif (10 pts) — préférence pour les entreprises en activité
     */
    private function computeConfidence(
        string $queriedNom,
        ?string $queriedCommune,
        string $resultNom,
        string $resultVille,
        string $etat,
    ): int {
        $score = 0;

        // --- Similarité nom (60 pts) ---
        $normQuery  = $this->normalize($queriedNom);
        $normResult = $this->normalize($resultNom);

        if ($normQuery !== '' && $normResult !== '') {
            similar_text($normQuery, $normResult, $pct);
            $score += (int) round($pct * 0.60);
        }

        // --- Correspondance commune (30 pts) ---
        if ($queriedCommune !== null && $resultVille !== '') {
            $normCommune = $this->normalize($queriedCommune);
            $normVille   = $this->normalize($resultVille);

            if ($normCommune === $normVille) {
                $score += 30;
            } elseif (str_contains($normVille, $normCommune) || str_contains($normCommune, $normVille)) {
                $score += 20;
            }
        }

        // --- Entreprise active (10 pts) ---
        if ($etat === 'A') {
            $score += 10;
        }

        return min(100, $score);
    }

    /**
     * Normalise une chaîne pour comparaison : minuscules, sans accents, sans ponctuation.
     */
    private function normalize(string $str): string
    {
        $str = mb_strtolower(trim($str));
        $str = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $str) ?: $str;
        $str = preg_replace('/[^a-z0-9\s]/', ' ', $str) ?? $str;
        $str = preg_replace('/\s+/', ' ', $str) ?? $str;

        return trim($str);
    }

    /**
     * Tente d'extraire le code département depuis la commune ou le département brut.
     * Ex: "Sisteron" → null (pas d'info), "04" → "04"
     */
    private function normalizeDepartement(?string $departement, ?string $commune): ?string
    {
        if ($departement === null) {
            return null;
        }

        // Nettoie les formes longues (ex: "alpes-de-haute-provence" → pas utilisable)
        $dept = preg_replace('/[^0-9A-Za-z]/', '', $departement);

        // Code département numérique 2-3 chars
        if (preg_match('/^\d{2,3}$/', $dept)) {
            return str_pad($dept, 2, '0', STR_PAD_LEFT);
        }

        return null;
    }
}
