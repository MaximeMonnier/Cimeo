<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Optimise les COUNT(DISTINCT siren) WHERE col IS NOT NULL de AdminStatusService::fetchBodaccScanAggregates().
 *
 * Avant : les index mono-colonne (capital_social), (nom_dirigeant), (inpi_enriched_at) ne couvraient pas `siren`.
 * MySQL devait faire un lookup PK aléatoire vers la ligne pour récupérer `siren` à chaque ligne matchée
 * (~750k–895k lignes), puis dédupliquer. Sur disque lent : COUNT(DISTINCT siren) WHERE capital_social IS NOT NULL
 * prenait ~263 s, nom_dirigeant > 220 s → la requête complète dépassait 700 s et le timeout PHP coupait avant
 * que le cache `admin.status.aggregates` puisse se peupler (page /admin jamais cachée, donc toujours lente).
 *
 * Après : index couvrants (col, siren) → scan index-only, plus aucun lookup PK.
 * COUNT(DISTINCT siren) WHERE capital_social IS NOT NULL : 263 s → 2,1 s. UNION ALL complet : 701 s → 8,3 s.
 * Les index mono-colonne deviennent redondants (préfixe gauche du composite) et sont supprimés
 * pour ne pas alourdir les écritures des crons d'enrichissement quotidiens → bilan net : 0 index ajouté.
 */
return new class extends Migration
{
    /** @var array<string, array{cols: array<string>, replaces: ?string}> */
    private array $covering = [
        'bodacc_scan_capital_siren_idx'   => ['cols' => ['capital_social', 'siren'],   'replaces' => 'bodacc_scan_capital_social_idx'],
        'bodacc_scan_dirigeant_siren_idx' => ['cols' => ['nom_dirigeant', 'siren'],    'replaces' => 'bodacc_scan_nom_dirigeant_idx'],
        'bodacc_scan_inpi_siren_idx'      => ['cols' => ['inpi_enriched_at', 'siren'],  'replaces' => 'bodacc_scan_inpi_enriched_at_index'],
    ];

    public function up(): void
    {
        Schema::table('bodacc_scan', function ($table) {
            foreach ($this->covering as $name => $def) {
                if (! $this->indexExists($name)) {
                    $table->index($def['cols'], $name);
                }
            }
        });

        // Supprime les index mono-colonne désormais couverts par le composite (préfixe gauche).
        foreach ($this->covering as $def) {
            if ($def['replaces'] && $this->indexExists($def['replaces'])) {
                Schema::table('bodacc_scan', fn ($table) => $table->dropIndex($def['replaces']));
            }
        }
    }

    public function down(): void
    {
        // Recrée les index mono-colonne d'origine, puis retire les composites.
        Schema::table('bodacc_scan', function ($table) {
            if (! $this->indexExists('bodacc_scan_capital_social_idx')) {
                $table->index(['capital_social'], 'bodacc_scan_capital_social_idx');
            }
            if (! $this->indexExists('bodacc_scan_nom_dirigeant_idx')) {
                $table->index(['nom_dirigeant'], 'bodacc_scan_nom_dirigeant_idx');
            }
            if (! $this->indexExists('bodacc_scan_inpi_enriched_at_index')) {
                $table->index(['inpi_enriched_at'], 'bodacc_scan_inpi_enriched_at_index');
            }
        });

        foreach (array_keys($this->covering) as $name) {
            if ($this->indexExists($name)) {
                Schema::table('bodacc_scan', fn ($table) => $table->dropIndex($name));
            }
        }
    }

    private function indexExists(string $name): bool
    {
        if (DB::getDriverName() !== 'mysql') {
            return false;
        }

        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', 'bodacc_scan')
            ->where('index_name', $name)
            ->exists();
    }
};
