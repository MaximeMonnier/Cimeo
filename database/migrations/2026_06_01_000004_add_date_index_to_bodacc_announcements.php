<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Optimise la page « Analytics » (AnalyticsRepository::getTimelineData), qui agrège les annonces
 * BODACC par mois sur une fenêtre glissante 6/12/24 mois — méthode exécutée HORS cache à chaque
 * requête HTTP (dépend de ?timeline_months).
 *
 * Avant : aucun index sur `bodacc_announcements.date` → MySQL faisait un FULL TABLE SCAN
 * (~285k lignes, dont les colonnes TEXT `content`/`bodacc_raw`) + temporary + filesort à chaque
 * requête :
 *   SELECT DATE_FORMAT(date,'%Y-%m'), COUNT(*) FROM bodacc_announcements
 *   WHERE date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH) GROUP BY month  → ~780 ms (6 mois) / ~880 ms (24 mois)
 *
 * Après : index simple sur `(date)` → range scan index-only (« Using index ») sur la seule
 * fenêtre demandée (6 mois = ~54k lignes au lieu de 285k), sans lire les lignes TEXT.
 *   EXPLAIN : type=range, key=bodacc_announcements_date_index, Extra="Using where; Using index"
 *   → getTimelineData(6) 780 ms → ~47 ms · getTimelineData(24) 880 ms → ~96 ms.
 *
 * Cf. OPTIMISATION.md §17 (OPT-R2). Migration idempotente (garde `information_schema.statistics`)
 * + down().
 */
return new class extends Migration
{
    private string $indexName = 'bodacc_announcements_date_index';

    public function up(): void
    {
        if (! $this->indexExists($this->indexName)) {
            Schema::table('bodacc_announcements', function ($table) {
                $table->index('date', $this->indexName);
            });
        }
    }

    public function down(): void
    {
        if ($this->indexExists($this->indexName)) {
            Schema::table('bodacc_announcements', fn ($table) => $table->dropIndex($this->indexName));
        }
    }

    private function indexExists(string $name): bool
    {
        if (DB::getDriverName() !== 'mysql') {
            return collect(Schema::getIndexes('bodacc_announcements'))
                ->contains('name', $name);
        }

        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', 'bodacc_announcements')
            ->where('index_name', $name)
            ->exists();
    }
};
