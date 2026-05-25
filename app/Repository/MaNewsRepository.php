<?php

namespace App\Repository;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Repository pour la table `ma_news` — articles de presse M&A.
 *
 * Gère la persistence (upsert, markProcessed) et la lecture paginée pour l'UI.
 */
class MaNewsRepository
{
    /**
     * Upserte un article de presse.
     *
     * @param  array{source: string, external_id: string, url: string, titre: string, resume: string|null, date_publication: string}  $data
     * @return bool  true si inséré, false si mis à jour
     */
    public function upsert(array $data): bool
    {
        $now = now();
        $inserted = DB::table('ma_news')->insertOrIgnore(array_merge($data, [
            'is_relevant'     => false,
            'claude_processed'=> false,
            'fetched_at'      => $now,
            'created_at'      => $now,
            'updated_at'      => $now,
        ]));

        if ($inserted === 1) {
            return true;
        }

        DB::table('ma_news')
            ->where('source', $data['source'])
            ->where('external_id', $data['external_id'])
            ->update([
                'url'              => $data['url'],
                'titre'            => $data['titre'],
                'resume'           => $data['resume'],
                'date_publication' => $data['date_publication'],
                'fetched_at'       => $now,
                'updated_at'       => $now,
            ]);

        return false;
    }

    /**
     * Retourne les articles non encore traités par Claude.
     */
    public function getUnprocessed(int $limit = 100): Collection
    {
        return DB::table('ma_news')
            ->where('claude_processed', false)
            ->orderBy('date_publication', 'desc')
            ->limit($limit)
            ->get(['id', 'titre', 'resume', 'source']);
    }

    /**
     * Marque un article comme traité par Claude et met à jour les champs extraits.
     *
     * @param  array{is_relevant: bool, type_operation: string|null, montant_euros: int|null, acheteur: string|null, cible: string|null, ville: string|null}  $extracted
     */
    public function markProcessed(int $id, array $extracted): void
    {
        DB::table('ma_news')
            ->where('id', $id)
            ->update(array_merge($extracted, [
                'claude_processed' => true,
                'updated_at'       => now(),
            ]));
    }

    /**
     * Met à jour le SIREN résolu pour un article.
     */
    public function updateSiren(int $id, string $siren, int $confidence): void
    {
        DB::table('ma_news')
            ->where('id', $id)
            ->update([
                'siren'             => $siren,
                'siren_confidence'  => $confidence,
                'siren_resolved_at' => now(),
                'updated_at'        => now(),
            ]);
    }

    /**
     * Retourne les articles paginés pour l'UI PresseMA.
     *
     * Filtre par défaut : uniquement les articles pertinents (`is_relevant = true`)
     * sauf si aucun filtre de recherche n'est appliqué (mode "tout voir").
     *
     * @param  array{source: string, type_operation: string, search: string, page: int}  $filters
     * @return array{data: array<object>, total: int, per_page: int, current_page: int, last_page: int}
     */
    public function getPaginated(array $filters, int $perPage = 20): array
    {
        $query = DB::table('ma_news')
            ->orderBy('date_publication', 'desc')
            ->orderBy('id', 'desc');

        // Filtre source — liste dynamique depuis la table (n'autorise que des valeurs existantes)
        if (! empty($filters['source']) && $filters['source'] !== 'all') {
            $validSources = DB::table('ma_news')
                ->distinct()
                ->pluck('source')
                ->filter()
                ->values()
                ->toArray();
            if (in_array($filters['source'], $validSources, true)) {
                $query->where('source', $filters['source']);
            }
        }

        // Filtre type_operation
        if (! empty($filters['type_operation']) && $filters['type_operation'] !== 'all') {
            $validTypes = ['acquisition', 'fusion', 'cession', 'rachat', 'prise_participation', 'reprise', 'levee_fonds'];
            if (in_array($filters['type_operation'], $validTypes, true)) {
                $query->where('type_operation', $filters['type_operation']);
            }
        }

        // Filtre secteur (LIKE)
        $secteur = trim($filters['secteur'] ?? '');
        if ($secteur !== '') {
            $esc = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $secteur);
            $query->where('secteur', 'LIKE', "%{$esc}%");
        }

        // Filtre is_pme
        if (isset($filters['is_pme']) && $filters['is_pme'] !== null) {
            $query->where('is_pme', (bool) $filters['is_pme']);
        }

        // Filtre recherche
        $search = trim($filters['search'] ?? '');
        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $query->where(function ($q) use ($escaped) {
                $q->where('titre', 'LIKE', "%{$escaped}%")
                  ->orWhere('acheteur', 'LIKE', "%{$escaped}%")
                  ->orWhere('cible', 'LIKE', "%{$escaped}%");
            });
        } else {
            // Sans recherche : afficher uniquement les articles pertinents
            $query->where('is_relevant', true);
        }

        $total = (clone $query)->count();
        $page  = max(1, (int) ($filters['page'] ?? 1));

        $rows = $query
            ->select([
                'id', 'source', 'titre', 'url', 'date_publication',
                'type_operation', 'montant_euros', 'acheteur', 'cible',
                'ville', 'is_relevant', 'siren',
                'secteur', 'is_pme', 'pays_acheteur',
            ])
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get()
            ->toArray();

        return [
            'data'         => $rows,
            'total'        => $total,
            'per_page'     => $perPage,
            'current_page' => $page,
            'last_page'    => max(1, (int) ceil($total / $perPage)),
        ];
    }

    /**
     * Retourne les articles déjà traités par Claude mais sans enrichissement Phase B.
     *
     * Utilisé par `ma:reprocess-enrichment` pour retrospectivement alimenter
     * secteur / is_pme / pays_acheteur sur les articles pre-Phase B.
     *
     * @return \Illuminate\Support\Collection<object{id: int, titre: string, resume: string|null, source: string}>
     */
    public function getProcessedWithoutEnrichment(int $limit = 100): \Illuminate\Support\Collection
    {
        return DB::table('ma_news')
            ->where('claude_processed', true)
            ->where('is_relevant', true)
            ->whereNull('secteur')
            ->orderBy('date_publication', 'desc')
            ->limit($limit)
            ->get(['id', 'titre', 'resume', 'source']);
    }

    /**
     * Met à jour uniquement les 3 champs d'enrichissement Phase B.
     *
     * Ne touche pas is_relevant, type_operation, acheteur, cible, etc.
     */
    public function updateEnrichmentOnly(int $id, ?string $secteur, ?bool $is_pme, ?string $pays_acheteur): void
    {
        DB::table('ma_news')
            ->where('id', $id)
            ->update([
                'secteur'       => $secteur,
                'is_pme'        => $is_pme,
                'pays_acheteur' => $pays_acheteur,
                'updated_at'    => now(),
            ]);
    }

    /**
     * Retourne les valeurs distinctes de secteur pour le dropdown de filtre.
     *
     * Uniquement sur les articles pertinents avec un secteur renseigné.
     *
     * @return string[]
     */
    public function getDistinctSecteurs(): array
    {
        return DB::table('ma_news')
            ->where('is_relevant', true)
            ->whereNotNull('secteur')
            ->where('secteur', '!=', '')
            ->distinct()
            ->orderBy('secteur')
            ->pluck('secteur')
            ->values()
            ->all();
    }

    /**
     * Retourne les KPIs pour l'en-tête de la page PresseMA.
     */
    public function getStats(): array
    {
        $today = Carbon::today()->toDateString();
        $row = DB::table('ma_news')
            ->selectRaw('SUM(CASE WHEN is_relevant = 1 THEN 1 ELSE 0 END) AS total_relevant')
            ->selectRaw('SUM(CASE WHEN is_relevant = 1 AND siren IS NOT NULL THEN 1 ELSE 0 END) AS total_resolves')
            ->selectRaw('SUM(CASE WHEN is_relevant = 1 AND date_publication = ? THEN 1 ELSE 0 END) AS total_today', [$today])
            ->selectRaw('SUM(CASE WHEN claude_processed = 0 THEN 1 ELSE 0 END) AS total_pending')
            ->first();

        return [
            'total'   => (int) ($row->total_relevant ?? 0),
            'resolves'=> (int) ($row->total_resolves ?? 0),
            'today'   => (int) ($row->total_today ?? 0),
            'pending' => (int) ($row->total_pending ?? 0),
        ];
    }
}
