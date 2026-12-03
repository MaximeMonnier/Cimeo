<?php

namespace App\Console\Commands;

use App\Services\NafService;
use App\Support\CacheKeys;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Réécrit les colonnes `famille` à partir du code NAF, quand la règle de classement a changé.
 *
 * ⚠️ La famille est CALCULÉE une fois puis STOCKÉE — recalculer à chaque affichage coûterait trop
 *    cher. Le revers : changer la règle dans le code ne met pas à jour ce qui est déjà écrit. Un
 *    filtre sur une famille nouvellement créée renvoie alors 0 résultat.
 *
 * ⚠️ Ce n'est PAS une traduction. Éclater une famille rend l'ancienne valeur ambiguë — une ligne
 *    `restauration_chr` peut être un hôtel (55) ou un restaurant (56). Seul le code NAF tranche,
 *    d'où un recalcul et non un mapping.
 *
 * Le stock des entreprises actives (`sirene_entreprises`) n'est plus traité ici : son chargement
 * mensuel recalcule sa famille selon la nomenclature (ADR-013).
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
        'vendeur_potentiels' => 'code_naf',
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
            $this->error('Table inconnue. Attendu : '.implode(', ', array_keys(self::CIBLES)));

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
        $this->info(number_format($total, 0, ',', ' ').' ligne(s) reclassée(s). Caches purgés.');

        return self::SUCCESS;
    }

    private function traiter(NafService $naf, string $table, string $colonne, bool $dryRun): int
    {
        $familleSql = $naf->buildFamilleSQL($colonne);

        // Ne compter/réécrire que ce qui CHANGE réellement : réécrire une valeur identique coûte
        // le même prix qu'une vraie correction.
        //
        // ⚠️ Le `famille IS NULL` n'est pas redondant : en SQL, `NULL <> 'x'` vaut NULL, donc FAUX.
        //    Sans lui, une ligne sans famille n'est jamais reclassée — et le `--dry-run` annonce
        //    « 0 ligne à reclasser » en toute confiance. La colonne est nullable.
        $aReclasser = DB::table($table)->whereRaw("famille IS NULL OR famille <> ({$familleSql})")->count();

        $this->line(sprintf('  %-22s %s ligne(s) à reclasser', $table, number_format($aReclasser, 0, ',', ' ')));

        if ($dryRun || $aReclasser === 0) {
            return $aReclasser;
        }

        $bar = $this->output->createProgressBar($aReclasser);
        $bar->start();

        do {
            $touchees = DB::table($table)
                ->whereRaw("famille IS NULL OR famille <> ({$familleSql})")
                ->limit(self::CHUNK)
                ->update(['famille' => DB::raw($familleSql)]);

            $bar->advance($touchees);
            DB::reconnect();
        } while ($touchees > 0);

        $bar->finish();
        $this->newLine();

        return $aReclasser;
    }

    /**
     * ⚠️ Sans purge, les listes déroulantes et les cercles de la carte continueraient d'afficher
     *    l'ancien découpage jusqu'à l'expiration de leur cache — la donnée serait juste, l'écran non.
     */
    private function purgerCaches(): void
    {
        foreach ([
            CacheKeys::CARTE_OPPORTUNITES,
            CacheKeys::CARTE_VENDEURS,
            CacheKeys::vendeurFamilles(),
        ] as $cle) {
            Cache::forget($cle);
        }
    }
}
