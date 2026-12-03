<?php

namespace App\Console\Commands;

use App\Support\CacheKeys;
use App\Support\NiveauOpportunite;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Réécrit le niveau stocké à partir du score, quand les bornes ont changé.
 *
 * ⚠️ Le niveau est DÉRIVÉ du score mais STOCKÉ, et tous les écrans lisent la colonne. Déplacer une
 *    borne dans `NiveauOpportunite` ne touche donc rien de ce qui est déjà écrit : mesuré après le
 *    passage à 75/65/55, **16 977 lignes sur 42 752 (39,7 %)** portaient un niveau faux, et le
 *    filtre « Faible » ne rendait que 5 entreprises au lieu de 8 757.
 *
 * ⚠️ Ce n'est PAS `scoring:calculate --force` : les scores restent justes, seul le palier est
 *    périmé. Recalculer les scores coûterait 3 requêtes par entreprise pour reconstruire une
 *    valeur déjà connue.
 */
class RecomputeOpportunityLevelsCommand extends Command
{
    protected $signature = 'scoring:recompute-levels
                            {--dry-run : Compte les lignes à reclasser sans rien écrire}';

    protected $description = 'Recalcule les niveaux stockés depuis le score (après un changement de bornes)';

    /**
     * Tables portant un niveau figé → [colonne de score, colonne de niveau].
     *
     * ⚠️ Depuis la bascule (#576), inutile pour `vendeur_potentiels`, où la chaîne de nuit recopie le niveau
     *    par l'empreinte de `scores:calculer-vendeurs` ; reste la voie de `CLAUDE.md` pour `opportunity_scores`
     *    jusqu'à son retrait (#577).
     */
    private const CIBLES = [
        'opportunity_scores' => ['score', 'level'],
        'vendeur_potentiels' => ['opportunity_score', 'opportunity_level'],
    ];

    public function handle(): int
    {
        set_time_limit(0);

        $dryRun = (bool) $this->option('dry-run');
        $total = 0;

        foreach (self::CIBLES as $table => [$colonneScore, $colonneNiveau]) {
            if (! DB::getSchemaBuilder()->hasTable($table)) {
                $this->warn("{$table} absente — ignorée.");

                continue;
            }

            $total += $this->traiter($table, $colonneScore, $colonneNiveau, $dryRun);
        }

        if ($dryRun) {
            $this->newLine();
            $this->info("[DRY-RUN] {$total} ligne(s) seraient reclassées.");

            return self::SUCCESS;
        }

        // ⚠️ Seul `vendeurTop(10)` porte `opportunity_level` ; `vendeurStats()` est purgée avec lui
        //    parce que le rebuild qui écrit cette table les traite en paire (TTL 26 h).
        Cache::deleteMultiple(array_merge(
            CacheKeys::ALL_SCORE_DEPENDENT,
            [CacheKeys::vendeurStats(), CacheKeys::vendeurTop(10)]
        ));

        $this->newLine();
        $this->info(number_format($total, 0, ',', ' ').' ligne(s) reclassée(s). Caches purgés.');

        return self::SUCCESS;
    }

    private function traiter(string $table, string $colonneScore, string $colonneNiveau, bool $dryRun): int
    {
        $case = NiveauOpportunite::sqlCase($colonneScore);

        // Ne compter/réécrire que ce qui CHANGE — et comparer avec `<=>`, pas `<>` : en SQL,
        // `NULL <> 'x'` vaut NULL, donc FAUX. Sans ça une ligne sans niveau n'est jamais reclassée
        // et le `--dry-run` annonce « 0 » en toute confiance.
        $aReclasser = DB::table($table)->whereRaw("NOT ({$colonneNiveau} <=> ({$case}))")->count();

        $this->line(sprintf('  %-22s %s ligne(s) à reclasser', $table, number_format($aReclasser, 0, ',', ' ')));

        if ($dryRun || $aReclasser === 0) {
            return $aReclasser;
        }

        DB::table($table)
            ->whereRaw("NOT ({$colonneNiveau} <=> ({$case}))")
            ->update([$colonneNiveau => DB::raw($case)]);

        return $aReclasser;
    }
}
