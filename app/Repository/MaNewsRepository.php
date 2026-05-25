<?php

namespace App\Repository;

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
        $existing = DB::table('ma_news')
            ->where('source', $data['source'])
            ->where('external_id', $data['external_id'])
            ->first();

        if ($existing) {
            // Mettre à jour le résumé si disponible (peut avoir été enrichi)
            DB::table('ma_news')
                ->where('id', $existing->id)
                ->update(['updated_at' => now()]);
            return false;
        }

        DB::table('ma_news')->insert(array_merge($data, [
            'is_relevant'     => false,
            'claude_processed'=> false,
            'fetched_at'      => now(),
            'created_at'      => now(),
            'updated_at'      => now(),
        ]));

        return true;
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
            $validSources = ['latribune', 'google_news_ma', 'google_news_opa', 'fusions_acquisitions'];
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
     * Retourne les KPIs pour l'en-tête de la page PresseMA.
     */
    public function getStats(): array
    {
        $row = DB::selectOne("
            SELECT
                SUM(is_relevant = 1)                                AS total_relevant,
                SUM(is_relevant = 1 AND siren IS NOT NULL)          AS total_resolves,
                SUM(is_relevant = 1 AND date_publication = CURDATE()) AS total_today,
                SUM(claude_processed = 0)                           AS total_pending
            FROM ma_news
        ");

        return [
            'total'   => (int) ($row->total_relevant ?? 0),
            'resolves'=> (int) ($row->total_resolves ?? 0),
            'today'   => (int) ($row->total_today ?? 0),
            'pending' => (int) ($row->total_pending ?? 0),
        ];
    }
}
