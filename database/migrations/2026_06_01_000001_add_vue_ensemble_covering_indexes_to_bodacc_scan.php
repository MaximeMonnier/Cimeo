<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Optimise la page « Vue d'ensemble » du Module Cessions (StatsController::page → buildVueEnsembleData
 * + SyntheseController::computeStats), vue par défaut year=0 (toutes années).
 *
 * Avant : pour year=0, ces méthodes agrègent SANS filtre scan_year. Aucun index ne commençant par
 * `type_annonce` (tous les composites mènent par `scan_year`), MySQL faisait un FULL TABLE SCAN de
 * bodacc_scan (1,12M lignes, dont la grosse colonne JSON `bodacc_raw`) à chaque reconstruction de cache :
 *   - buildVueEnsembleData : SUM(type_annonce=…)/SUM(… cession_type=…) sans WHERE  → ~25 s
 *   - computeStats : COUNT WHERE type_annonce='cession_fonds' AND sous_type … (~7 s),
 *                    COUNT/SUM WHERE type_annonce='cession_fonds' AND prix_cession>0 (~6 s),
 *                    DISTINCT siren WHERE type_annonce='cession_fonds' AND sous_type … (~8 s)
 *   → page cold ~74 s (cachée, donc warm ~ms, mais cold subi à chaque expiration / changement d'année).
 *
 * Après : index COUVRANTS menés par `type_annonce` → scan index-only (« Using index »), plus de full
 * scan des lignes JSON.
 *   - (type_annonce, cession_type)        : aggregat buildVueEnsembleData  25 s → 0,7 s
 *   - (type_annonce, sous_type, siren)    : COUNT + DISTINCT siren computeStats (index-only)
 *   - (type_annonce, prix_cession)        : COUNT/SUM prix_cession computeStats (index-only)
 *   → buildVueEnsembleData 42,8 s → 3,0 s, computeStats 31,6 s → 9,2 s, page cold ~74 s → ~12 s.
 *
 * Cf. PATTERNS.md §6 Technique 5 (index couvrant obligatoire) + OPTIMISATION.md §14.
 * L'index mono-colonne existant `bodacc_scan_2025_type_annonce_index (type_annonce)` est CONSERVÉ
 * volontairement : il reste le plus étroit pour les lookups `WHERE type_annonce=…` non couverts, et
 * le surcoût d'écriture d'un index enum mono-colonne est négligeable.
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
