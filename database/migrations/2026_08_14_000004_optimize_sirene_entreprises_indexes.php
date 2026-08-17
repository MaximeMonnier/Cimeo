<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * OPT-EA1 — index de tri et de filtre de la page « Entreprises actives ».
 *
 * ── Ce que corrige cette migration ─────────────────────────────────────────────
 *
 * Mesuré sur 4 318 205 lignes (buffer pool 4 Go), tris déclenchés au clic :
 *   tri par secteur  6 206 ms · par nom 5 665 ms · par ville 5 417 ms
 *   tri par effectif 4 524 ms · filtre catégorie 2 288 ms
 *
 * Deux causes, cumulées :
 *
 * 1. Le départage des ex-aequo portait sur `siren`, absent des index secondaires.
 *    InnoDB y glisse la CLÉ PRIMAIRE (`id`) : `ORDER BY col, id` est servi par le
 *    simple index `(col)`, `ORDER BY col, siren` ne l'est pas. Corrigé dans
 *    `SireneRepository::applySort` — mesuré 2 793 ms → 1 ms sur le tri par effectif.
 *
 * 2. `raison_sociale` et `famille` n'avaient pas d'index, et portaient une garde
 *    « valeurs manquantes en fin » en tête de l'`ORDER BY` — laquelle aurait de toute
 *    façon annulé l'index (`PATTERNS.md` §6 Technique 6). Or ces deux colonnes sont
 *    remplies à **100,00 %** : la garde ne protégeait de rien. Retirée, l'index devient
 *    utile. `ville` (21,9 % de vides) et `forme_juridique` (0,48 %) la conservent et
 *    restent donc en filesort — arbitrage assumé pour un tri déclenché au clic.
 *
 * ── Détail des index ───────────────────────────────────────────────────────────
 *
 *   `(date_creation, siren)` → `(date_creation)`
 *        Le tri par défaut départage désormais sur `id`, qu'InnoDB ajoute lui-même.
 *        Garder `siren` dans l'index n'apporte plus rien et l'alourdit.
 *
 *   `(raison_sociale)`  tri par nom     — longueur moyenne 14 caractères
 *   `(famille)`         tri par secteur — l'index `(famille, departement)` existant ne
 *                       sert PAS ce tri : après `famille`, il ordonne par `departement`
 *                       et non par la clé primaire.
 *   `(categorie_entreprise, date_creation)`  filtre PME/ETI/GE + tri par défaut dans la
 *                       foulée, sans filesort intermédiaire.
 *
 * Migration idempotente : chaque opération est gardée par `information_schema.statistics`.
 */
return new class extends Migration
{
    private const TABLE = 'sirene_entreprises';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        // `siren` devient inutile dans cet index : le départage se fait sur la clé primaire.
        $this->dropIndexIfExists('sirene_ent_creation_siren_idx');
        $this->addIndexIfMissing('sirene_ent_creation_idx', ['date_creation']);

        $this->addIndexIfMissing('sirene_ent_raison_idx', ['raison_sociale']);
        $this->addIndexIfMissing('sirene_ent_famille_idx', ['famille']);
        $this->addIndexIfMissing('sirene_ent_categorie_creation_idx', ['categorie_entreprise', 'date_creation']);
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        $this->dropIndexIfExists('sirene_ent_categorie_creation_idx');
        $this->dropIndexIfExists('sirene_ent_famille_idx');
        $this->dropIndexIfExists('sirene_ent_raison_idx');
        $this->dropIndexIfExists('sirene_ent_creation_idx');
        $this->addIndexIfMissing('sirene_ent_creation_siren_idx', ['date_creation', 'siren']);
    }

    private function indexExists(string $name): bool
    {
        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', self::TABLE)
            ->where('index_name', $name)
            ->exists();
    }

    private function addIndexIfMissing(string $name, array $colonnes): void
    {
        if ($this->indexExists($name)) {
            return;
        }

        Schema::table(self::TABLE, fn ($table) => $table->index($colonnes, $name));
    }

    private function dropIndexIfExists(string $name): void
    {
        if (! $this->indexExists($name)) {
            return;
        }

        Schema::table(self::TABLE, fn ($table) => $table->dropIndex($name));
    }
};
