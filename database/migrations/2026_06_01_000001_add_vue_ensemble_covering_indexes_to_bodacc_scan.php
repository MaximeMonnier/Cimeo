<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Optimise la page « Vue d'ensemble » du Module Cessions (StatsController::page → buildVueEnsembleData
 * + SyntheseController::computeStats), vue par défaut year=0 (toutes années).
 *
 * ⚠️ Pour year=0 ces méthodes agrègent SANS filtre `scan_year`, or tous les composites de
 * `bodacc_scan` mènent par `scan_year` — MySQL faisait donc un FULL TABLE SCAN (1,12 M de lignes
 * avec la colonne JSON `bodacc_raw`) à chaque reconstruction de cache. Page cold ~74 s.
 *
 * Ces index COUVRANTS menés par `type_annonce` rendent les agrégats index-only :
 *   – (type_annonce, cession_type)     → agrégat `buildVueEnsembleData`
 *   – (type_annonce, sous_type, siren) → COUNT + DISTINCT siren de `computeStats`
 *   – (type_annonce, prix_cession)     → COUNT/SUM prix de `computeStats`
 * Page cold ~74 s → ~12 s. Cf. PATTERNS.md §6 Technique 5.
 *
 * ⚠️ L'index mono-colonne `(type_annonce)` est CONSERVÉ volontairement : il reste le plus étroit
 * pour les lookups non couverts, pour un surcoût d'écriture négligeable.
 */
return new class extends Migration
{
    /** @var array<string, array<string>> */
    private array $covering = [
        'bodacc_scan_type_cession_idx'        => ['type_annonce', 'cession_type'],
        'bodacc_scan_type_soustype_siren_idx' => ['type_annonce', 'sous_type', 'siren'],
        'bodacc_scan_type_prix_idx'           => ['type_annonce', 'prix_cession'],
    ];

    public function up(): void
    {
        Schema::table('bodacc_scan', function ($table) {
            foreach ($this->covering as $name => $cols) {
                if (! $this->indexExists($name)) {
                    $table->index($cols, $name);
                }
            }
        });
    }

    public function down(): void
    {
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
