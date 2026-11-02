<?php

namespace App\Console\Commands;

use App\Services\NafService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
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
     * ⚠️ Sans ça la passe durait **2 h 23** sur `sirene_entreprises`, quand la colonne portait
     *    trois index. Elle en porte deux, donc chaque ligne réécrite en réindexe deux. Mesuré sur
     *    50 000 lignes avec trois index : 99,3 s avec, 1,87 s sans (×53), 53 s pour les
     *    reconstruire (deux : non mesuré, supposé plus court). Total ramené à ~5 min.
     *
     * ⚠️ Tout index de cette liste est recréé s'il manque : l'index `(famille, departement)`
     *    en est sorti avec la migration `2026_11_02_000005`, qui le supprime.
     */
    private const INDEXES = [
        'sirene_entreprises' => [
            'sirene_ent_famille_idx' => '(famille)',
            'sirene_ent_dept_famille_idx' => '(departement, famille)',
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

        // Ne compter/réécrire que ce qui CHANGE réellement — sur 4,3 M de lignes, réécrire une
        // valeur identique coûte le même prix qu'une vraie correction.
        //
        // ⚠️ Le `famille IS NULL` n'est pas redondant : en SQL, `NULL <> 'x'` vaut NULL, donc FAUX.
        //    Sans lui, une ligne sans famille n'est jamais reclassée — et le `--dry-run` annonce
        //    « 0 ligne à reclasser » en toute confiance. Les deux colonnes sont nullables.
        $aReclasser = DB::table($table)->whereRaw("famille IS NULL OR famille <> ({$familleSql})")->count();

        $this->line(sprintf('  %-22s %s ligne(s) à reclasser', $table, number_format($aReclasser, 0, ',', ' ')));

        if ($dryRun) {
            $this->signalerIndexManquants($table);

            return $aReclasser;
        }

        // ⚠️ Sortir ici SANS restaurer les index laissait la panne intacte dans la seule fenêtre où
        //    elle se produit : un SIGKILL pendant `ADD INDEX` (~53 s) laisse les lignes déjà toutes
        //    reclassées ET les index absents — donc 0 ligne à reclasser à la relance, donc un retour
        //    immédiat en succès. La commande se disait réparatrice et ne réparait que le cas où il
        //    restait du travail. Restaurer d'abord, sortir ensuite.
        if ($aReclasser === 0) {
            $this->restaurerIndex($table, self::INDEXES[$table] ?? []);

            return 0;
        }

        $this->sansIndex($table, function () use ($table, $familleSql, $aReclasser) {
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
        });

        return $aReclasser;
    }

    /**
     * ⚠️ La restauration se fait depuis `INDEXES`, JAMAIS depuis ce qui était présent avant le
     *    DROP. Un `finally` ne protège pas d'un SIGKILL (OOM, redémarrage, SSH coupé) : les index
     *    restent alors absents — et une relance les trouvant absents n'en droppait aucun, donc
     *    n'en recréait aucun. La panne se réparait donc en… ne se réparant jamais.
     */
    private function sansIndex(string $table, callable $travail): void
    {
        $definitions = self::INDEXES[$table] ?? [];

        if ($definitions === []) {
            $travail();

            return;
        }

        foreach ($this->indexPresents($table, $definitions) as $nom) {
            DB::statement("ALTER TABLE {$table} DROP INDEX {$nom}");
        }

        try {
            $travail();
        } finally {
            $this->restaurerIndex($table, $definitions);
        }
    }

    /** `--dry-run` ne répare rien, mais doit le DIRE : c'est souvent la première commande relancée. */
    private function signalerIndexManquants(string $table): void
    {
        $definitions = self::INDEXES[$table] ?? [];
        $manquants = array_diff(array_keys($definitions), $this->indexPresents($table, $definitions)->all());

        if ($manquants !== []) {
            $this->warn(sprintf(
                '  %-22s index absent(s) : %s — une passe réelle les recréera.',
                $table,
                implode(', ', $manquants)
            ));
        }
    }

    /**
     * Recrée tout index déclaré et actuellement absent — y compris ceux qu'une passe précédente
     * a laissés tomber. C'est ce qui rend la réparation possible par simple relance.
     */
    private function restaurerIndex(string $table, array $definitions): void
    {
        if ($definitions === []) {
            return;
        }

        $presents = $this->indexPresents($table, $definitions);

        foreach ($definitions as $nom => $colonnes) {
            if ($presents->contains($nom)) {
                continue;
            }

            DB::statement("ALTER TABLE {$table} ADD INDEX {$nom} {$colonnes}");
        }

        // Contrôle de sortie : un index absent ne lèverait rien à l'usage — la page ralentit, elle
        // ne casse pas. Un run vert ne prouve donc pas que l'index existe.
        $manquants = array_diff(array_keys($definitions), $this->indexPresents($table, $definitions)->all());

        if ($manquants !== []) {
            throw new \RuntimeException(sprintf(
                'Index non restaurés sur %s : %s. Les recréer À LA MAIN avant toute relance.',
                $table,
                implode(', ', $manquants)
            ));
        }
    }

    /** @return Collection<int, string> */
    private function indexPresents(string $table, array $definitions): Collection
    {
        return collect(DB::select("SHOW INDEX FROM {$table}"))
            ->pluck('Key_name')
            ->intersect(array_keys($definitions))
            ->unique()
            ->values();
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
