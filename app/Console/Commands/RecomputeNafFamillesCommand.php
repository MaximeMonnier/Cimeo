<?php

namespace App\Console\Commands;

use App\Services\NafService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Réécrit les colonnes `famille` à partir du code NAF, quand la règle de classement a changé.
 *
 * ⚠️ La famille est CALCULÉE une fois puis STOCKÉE — recalculer à chaque affichage coûterait trop
 *    cher sur 4,3 M de lignes. Le revers : changer la règle dans le code ne met pas à jour ce qui
 *    est déjà écrit. Un filtre sur une famille nouvellement créée renvoie alors 0 résultat.
 *
 * ⚠️ Ce n'est PAS une traduction. Éclater une famille rend l'ancienne valeur ambiguë — une ligne
 *    `restauration_chr` peut être un hôtel (55) ou un restaurant (56). Seul le code NAF tranche,
 *    d'où un recalcul et non un mapping.
 *
 * Prévu pour resservir : la NAF 2025 renumérote les codes et imposera la même passe.
 */
class RecomputeNafFamillesCommand extends Command
{
    protected $signature = 'naf:recompute-familles
                            {--table=      : Une seule table (défaut : toutes celles qui stockent une famille)}
                            {--dry-run     : Compte les lignes à reclasser sans rien écrire}';

    protected $description = 'Recalcule les colonnes `famille` depuis le code NAF (après un changement de règle)';

    /**
     * Tables portant une famille figée → colonne de code NAF correspondante.
     *
     * ⚠️ `vendeur_potentiels` est de toute façon reconstruite chaque nuit par
     *    `vendeur:rebuild-potentiels` — la traiter ici évite juste d'attendre 00h45.
     */
    private const CIBLES = [
        'sirene_entreprises' => 'code_naf',
        'vendeur_potentiels' => 'code_naf',
    ];

    /**
     * Index à retirer avant réécriture, puis à recréer.
     *
     * ⚠️ Sans ça la passe dure **2 h 23** sur `sirene_entreprises` : la colonne porte trois index,
     *    donc chaque ligne réécrite en réindexe trois. Mesuré sur 50 000 lignes : 99,3 s avec les
     *    index, 1,87 s sans (×53). Reconstruire les trois coûte 53 s. Total ramené à ~5 min.
     */
    private const INDEXES = [
        'sirene_entreprises' => [
            'sirene_ent_famille_idx'      => '(famille)',
            'sirene_ent_dept_famille_idx' => '(departement, famille)',
            'sirene_ent_famille_dept_idx' => '(famille, departement)',
        ],
    ];

    private const CHUNK = 100000;

    public function handle(NafService $naf): int
    {
        set_time_limit(0);

        $dryRun = (bool) $this->option('dry-run');
        $tables = $this->option('table')
            ? array_intersect_key(self::CIBLES, [$this->option('table') => true])
            : self::CIBLES;

        if ($tables === []) {
            $this->error("Table inconnue. Attendu : " . implode(', ', array_keys(self::CIBLES)));

            return self::FAILURE;
        }

        $total = 0;

        foreach ($tables as $table => $colonne) {
            if (! DB::getSchemaBuilder()->hasTable($table)) {
                $this->warn("{$table} absente — ignorée.");
                continue;
            }

            $total += $this->traiter($naf, $table, $colonne, $dryRun);
        }

        if ($dryRun) {
            $this->newLine();
            $this->info("[DRY-RUN] {$total} ligne(s) seraient reclassées.");

            return self::SUCCESS;
        }

        $this->purgerCaches();

        $this->newLine();
        $this->info(number_format($total, 0, ',', ' ') . ' ligne(s) reclassée(s). Caches purgés.');

        return self::SUCCESS;
    }

    private function traiter(NafService $naf, string $table, string $colonne, bool $dryRun): int
    {
        $familleSql = $naf->buildFamilleSQL($colonne);

        // Ne compter/réécrire que ce qui CHANGE réellement — sur 4,3 M de lignes, réécrire une
        // valeur identique coûte le même prix qu'une vraie correction.
        $aReclasser = DB::table($table)->whereRaw("famille <> ({$familleSql})")->count();

        $this->line(sprintf('  %-22s %s ligne(s) à reclasser', $table, number_format($aReclasser, 0, ',', ' ')));

        if ($dryRun || $aReclasser === 0) {
            return $aReclasser;
        }

        $this->sansIndex($table, function () use ($table, $familleSql, $aReclasser) {
            $bar = $this->output->createProgressBar($aReclasser);
            $bar->start();

            do {
                $touchees = DB::table($table)
                    ->whereRaw("famille <> ({$familleSql})")
                    ->limit(self::CHUNK)
                    ->update(['famille' => DB::raw($familleSql)]);

                $bar->advance($touchees);
                DB::reconnect();
            } while ($touchees > 0);

            $bar->finish();
            $this->newLine();
        });

        return $aReclasser;
    }

    /**
     * Les index sont recréés dans un `finally` : une passe interrompue ne doit jamais laisser
     * `sirene_entreprises` sans index — la page « Entreprises actives » repasserait en scan
     * complet sur 4,3 M de lignes à chaque chargement.
     */
    private function sansIndex(string $table, callable $travail): void
    {
        $definitions = self::INDEXES[$table] ?? [];

        if ($definitions === []) {
            $travail();

            return;
        }

        $presents = collect(DB::select("SHOW INDEX FROM {$table}"))
            ->pluck('Key_name')
            ->intersect(array_keys($definitions))
            ->unique();

        foreach ($presents as $nom) {
            DB::statement("ALTER TABLE {$table} DROP INDEX {$nom}");
        }

        try {
            $travail();
        } finally {
            foreach ($presents as $nom) {
                DB::statement("ALTER TABLE {$table} ADD INDEX {$nom} " . $definitions[$nom]);
            }
        }
    }

    /**
     * ⚠️ Sans purge, les listes déroulantes et les cercles de la carte continueraient d'afficher
     *    l'ancien découpage jusqu'à 24 h — la donnée serait juste, l'écran non.
     */
    private function purgerCaches(): void
    {
        foreach ([
            \App\Support\CacheKeys::ENTREPRISES_ACTIVES_FAMILLES,
            \App\Support\CacheKeys::CARTE_OPPORTUNITES,
            \App\Support\CacheKeys::CARTE_VENDEURS,
            \App\Support\CacheKeys::VENDEUR_FAMILLES,
        ] as $cle) {
            Cache::forget($cle);
        }
    }
}
