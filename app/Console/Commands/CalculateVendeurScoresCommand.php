<?php

namespace App\Console\Commands;

use App\Services\Scoring\VendeurScorer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CalculateVendeurScoresCommand extends Command
{
    protected $signature = 'vendeur:calculate-scores
                            {--limit= : Limiter le nombre de SIRENs à traiter}
                            {--force : Recalculer même si le score existe déjà}';

    protected $description = 'Calcule les scores de probabilité de cession pour les vendeurs potentiels';

    public function handle(VendeurScorer $scorer): int
    {
        set_time_limit(0);
        ini_set('memory_limit', '512M');

        if (DB::getDriverName() !== 'mysql') {
            $this->warn('Commande vendeur:calculate-scores non supportée hors MySQL (requêtes JSON/GROUP_CONCAT spécifiques).');

            return self::SUCCESS;
        }

        $this->info('Calcul des scores de probabilité de cession (Module Vendeur)...');
        $this->newLine();

        // Fenêtre 24 mois (même logique que VendeurRepository)
        $cutoff    = now()->subMonths(24)->format('Y-m-d');
        $scanYears = $this->resolveScanYears();

        $cessionSub = DB::table('bodacc_scan')
            ->selectRaw('DISTINCT siren AS cs')
            ->where('type_annonce', 'cession_fonds')
            ->whereIn('scan_year', [2024, 2025])
            ->whereNotNull('siren')
            ->where('siren', '!=', '');

        if (DB::getDriverName() === 'mysql') {
            DB::statement('SET SESSION group_concat_max_len = 65536');
        }

        $companiesSub = DB::table('companies')
            ->selectRaw('siren, MAX(id) AS id')
            ->whereNull('deleted_at')
            ->groupBy('siren');

        $query = DB::table('bodacc_scan AS m')
            ->leftJoinSub($cessionSub, 'cessed', fn ($j) => $j->on('cessed.cs', '=', 'm.siren'))
            ->leftJoinSub($companiesSub, 'c', fn ($j) => $j->on('c.siren', '=', 'm.siren'))
            ->select([
                'm.siren',
                DB::raw('MAX(c.id) AS company_id'),
                DB::raw("NULLIF(MAX(NULLIF(TRIM(m.raison_sociale), '')), '') AS raison_sociale"),
                DB::raw('MAX(m.code_naf) AS code_naf'),
                DB::raw('MAX(m.date_naissance_dirigeant) AS date_naissance_dirigeant'),
                DB::raw('MAX(m.date_creation_entreprise) AS date_creation_entreprise'),
                DB::raw('COUNT(DISTINCT m.id) AS nb_signaux'),
                DB::raw('MAX(m.date_publication) AS dernier_signal'),
                // Types de signaux — nécessaire pour TypeSignauxCriterion (20pts)
                DB::raw("GROUP_CONCAT(DISTINCT
                    CASE
                        WHEN LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.modificationsgenerales')), '')) LIKE '%dirigeant%'
                          OR LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.modificationsgenerales')), '')) LIKE '%administrat%'
                          OR LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.modificationsgenerales')), '')) LIKE '%gérant%'
                            THEN 'direction'
                        WHEN LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.modificationsgenerales')), '')) LIKE '%capital%'
                            THEN 'capital'
                        WHEN LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.modificationsgenerales')), '')) LIKE '%siège%'
                          OR LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.modificationsgenerales')), '')) LIKE '%siege%'
                            THEN 'siege'
                        WHEN LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.modificationsgenerales')), '')) LIKE '%activit%'
                            THEN 'activite'
                        ELSE 'autre'
                    END
                ORDER BY m.date_publication DESC SEPARATOR ','
                ) AS types_signaux"),
            ])
            ->whereIn('m.scan_year', $scanYears)
            ->where('m.type_annonce', 'modification')
            ->where('m.date_publication', '>=', $cutoff)
            ->whereNotNull('m.siren')
            ->where('m.siren', '!=', '')
            ->whereNull('cessed.cs');

        if (! $this->option('force')) {
            $query->leftJoin('vendeur_scores AS vs', 'vs.siren', '=', 'm.siren')
                ->whereNull('vs.siren');
        }

        $query->groupBy('m.siren');

        $limit = $this->option('limit') ? (int) $this->option('limit') : null;

        // Count séparé sans GROUP BY — count() sur un GROUP BY retourne toujours 1 dans Laravel.
        $countQuery = DB::table('bodacc_scan AS m')
            ->leftJoinSub($cessionSub, 'cessed', fn ($j) => $j->on('cessed.cs', '=', 'm.siren'))
            ->whereIn('m.scan_year', $scanYears)
            ->where('m.type_annonce', 'modification')
            ->where('m.date_publication', '>=', $cutoff)
            ->whereNotNull('m.siren')
            ->where('m.siren', '!=', '')
            ->whereNull('cessed.cs');

        if (! $this->option('force')) {
            $countQuery->leftJoin('vendeur_scores AS vs', 'vs.siren', '=', 'm.siren')
                ->whereNull('vs.siren');
        }

        $total = $countQuery->distinct()->count('m.siren');

        if ($limit !== null) {
            $total = min($total, $limit);
        }

        if ($total === 0) {
            $this->warn('Aucun vendeur potentiel à traiter.');
            return self::SUCCESS;
        }

        $this->info("Vendeurs potentiels à traiter : {$total}");
        $this->newLine();

        $stats = ['processed' => 0, 'tres_probable' => 0, 'probable' => 0, 'possible' => 0, 'faible' => 0, 'errors' => 0];
        $bar   = $this->output->createProgressBar($total);
        $bar->setFormat('very_verbose');

        $processed = 0;
        $query->orderBy('m.siren')->chunk(500, function ($rows) use ($scorer, &$stats, &$processed, $bar, $limit) {
            foreach ($rows as $row) {
                if ($limit !== null && $processed >= $limit) {
                    return false;
                }

                try {
                    $data         = (array) $row;
                    $vendeurScore = $scorer->score($data);

                    DB::table('vendeur_scores')->updateOrInsert(
                        ['siren' => $data['siren']],
                        [
                            'score'          => $vendeurScore->score,
                            'level'          => $vendeurScore->level,
                            'confidence'     => $vendeurScore->confidence,
                            'details'        => json_encode($vendeurScore->criteria, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE) ?: '{}',
                            'recommendation' => $vendeurScore->recommendation,
                            'calculated_at'  => now(),
                            'updated_at'     => now(),
                            'created_at'     => now(),
                        ]
                    );

                    $stats['processed']++;
                    $stats[$vendeurScore->level]++;
                } catch (\Throwable $e) {
                    $stats['errors']++;
                    $this->error("\nErreur pour {$row->siren}: {$e->getMessage()}");
                }

                $processed++;
                $bar->advance();
            }
        });

        $bar->finish();
        $this->newLine(2);

        // Invalider les caches dashboard + analyse pour refléter les nouveaux scores.
        //
        // ⚠️ Ces deux clés étaient restées en `v3`/`v1` alors que le repository écrit `v5`/`v6` :
        //    la commande purgeait donc des clés que plus personne ne lisait. Un `Cache::forget`
        //    désaligné ne lève rien — c'est `vendeur:rebuild-potentiels` (00h45) qui rattrapait.
        Cache::forget('vendeur.stats.v5');
        Cache::forget('vendeur.analyse.v5.' . md5(''));

        $this->info('Calcul termine !');
        $this->newLine();

        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['SIRENs traités', $stats['processed']],
                ['Erreurs', $stats['errors']],
                ['', ''],
                ['Tres probable (>=70)', $stats['tres_probable'] . ' (' . $this->pct($stats['tres_probable'], $stats['processed']) . ')'],
                ['Probable (50-69)', $stats['probable'] . ' (' . $this->pct($stats['probable'], $stats['processed']) . ')'],
                ['Possible (30-49)', $stats['possible'] . ' (' . $this->pct($stats['possible'], $stats['processed']) . ')'],
                ['Faible (<30)', $stats['faible'] . ' (' . $this->pct($stats['faible'], $stats['processed']) . ')'],
            ]
        );

        return self::SUCCESS;
    }

    private function resolveScanYears(): array
    {
        $years = [];
        for ($i = 0; $i <= 2; $i++) {
            $years[] = (int) now()->subMonths($i * 12)->format('Y');
        }

        return array_values(array_unique($years));
    }

    private function pct(int $value, int $total): string
    {
        if ($total === 0) {
            return '0%';
        }

        return round(($value / $total) * 100, 1) . '%';
    }
}
