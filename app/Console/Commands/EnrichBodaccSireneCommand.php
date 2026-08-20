<?php

namespace App\Console\Commands;

use App\Models\BodaccScan;
use App\Services\BodaccScanService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Enrichit les enregistrements bodacc_scan non enrichis via l'API INSEE (SIRENE).
 *
 * Idempotent (ignore les SIREN dont `enriched_at` est renseigné) et indépendant du scan.
 *
 * ⚠️ `--reset-errors` dépoisonne les lignes dont `sirene_raw` contient une réponse d'erreur
 * (ex. HTTP 429) mais qui avaient été marquées `enriched_at` à tort — 480 076 lignes sur
 * 2022-2023, cf. CLAUDE.md §8.1. Action autonome : remet `enriched_at`/`sirene_raw` à NULL puis
 * s'arrête, les runs normaux reprennent ensuite ces SIREN. À lancer UNE fois par année.
 */
class EnrichBodaccSireneCommand extends Command
{
    protected $signature = 'bodacc:enrich-sirene
                            {--year=2025    : Année des enregistrements à enrichir}
                            {--all-years    : Traiter toutes les années (ignore --year)}
                            {--offset=0     : Point de départ dans la liste des SIREN non enrichis}
                            {--limit=       : Nombre maximum de SIREN à enrichir (défaut : tous)}
                            {--delay=200    : Délai entre chaque appel INSEE en millisecondes}
                            {--siren=       : SIREN spécifique à enrichir}
                            {--priority     : Restreint aux SIREN réellement affichés (vendeurs potentiels + cessions)}
                            {--reset-errors : Remet à NULL enriched_at/sirene_raw des lignes contenant une réponse d\'erreur API, puis s\'arrête}
                            {--dry-run      : Avec --reset-errors : compte les lignes sans rien modifier}';

    protected $description = 'Enrichit les enregistrements BODACC non enrichis via l\'API INSEE (SIRENE)';

    public function handle(BodaccScanService $service): int
    {
        set_time_limit(0);
        ini_set('memory_limit', '512M');

        $allYears = (bool) $this->option('all-years');
        $year     = $allYears ? null : (int) $this->option('year');
        $delay    = max(100, (int) $this->option('delay'));
        $offset   = max(0, (int) $this->option('offset'));
        $siren    = $this->option('siren');

        if ($this->option('reset-errors')) {
            return $this->resetErroredRows($allYears ? null : $year, (bool) $this->option('dry-run'));
        }

        if ($siren) {
            $this->info("Enrichissement du SIREN : {$siren}");
            $service->enrichWithSirene($siren, $year ?? 2025);
            $this->info('✅ Terminé');
            return self::SUCCESS;
        }

        $this->info('📅 Années ciblées : ' . ($allYears ? 'toutes' : $year));

        // Récupère les SIREN distincts non enrichis
        $query = BodaccScan::whereNull('enriched_at')
            ->select('siren')
            ->distinct()
            ->orderBy('siren');

        if ($year !== null) {
            $query->where('scan_year', $year);
        }

        // L'ordre naturel est alphabétique : sur un backfill d'année entière, les SIREN qui
        // alimentent réellement un écran arrivent au hasard. `--priority` les traite d'abord —
        // le débit étant plafonné par l'INSEE, c'est le seul levier disponible.
        // Mesuré le 20/08/2026 sur 2026 : 103 577 SIREN prioritaires sur 179 830 non enrichis.
        if ($this->option('priority')) {
            $query->where(function ($q) {
                $q->where('type_annonce', 'cession_fonds')
                  ->orWhereExists(fn ($sub) => $sub->selectRaw('1')
                      ->from('vendeur_potentiels as vp')
                      ->whereColumn('vp.siren', 'bodacc_scan.siren'));
            });
            $this->info('🎯 Périmètre prioritaire : cessions + vendeurs potentiels');
        }

        $available = $query->count();

        $limit = $this->option('limit') !== null ? (int) $this->option('limit') : $available;
        $total = min($limit, max(0, $available - $offset));

        $query->skip($offset)->take($limit);

        if ($total === 0) {
            $this->info('✅ Tous les enregistrements sont déjà enrichis.');
            return self::SUCCESS;
        }

        $this->info("📊 {$total} SIREN à enrichir — offset {$offset}, délai {$delay}ms (total non enrichis : {$available})");
        $this->newLine();

        $bar = $this->output->createProgressBar($total);
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% %message%');
        $bar->setMessage('Démarrage...');
        $bar->start();

        $success = 0;
        $failed  = 0;

        foreach ($query->cursor() as $row) {
            $siren = $row->siren;
            $bar->setMessage("SIREN {$siren}");

            $beforeQuery = BodaccScan::where('siren', $siren)->whereNotNull('enriched_at');
            if (!$allYears) {
                $beforeQuery->where('scan_year', $year);
            }
            $beforeCount = $beforeQuery->count();

            $service->enrichWithSirene($siren, $allYears ? 0 : $year, $allYears);

            $afterQuery = BodaccScan::where('siren', $siren)->whereNotNull('enriched_at');
            if (!$allYears) {
                $afterQuery->where('scan_year', $year);
            }
            $afterCount = $afterQuery->count();

            if ($afterCount > $beforeCount) {
                $success++;
            } else {
                $failed++;
            }

            $bar->advance();
            usleep($delay * 1000);
        }

        $bar->setMessage('Terminé');

        $bar->finish();
        $this->newLine(2);

        $totalEnriched = BodaccScan::whereNotNull('enriched_at');
        if ($year !== null) {
            $totalEnriched->where('scan_year', $year);
        }

        $this->info('📈 Résultats :');
        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['Années',         $allYears ? 'toutes' : $year],
                ['SIREN traités',  $total],
                ['Enrichis',       "<fg=green>{$success}</>"],
                ['Échecs/ignorés', $failed > 0 ? "<fg=red>{$failed}</>" : $failed],
                ['Total enrichis en base', $totalEnriched->count()],
            ]
        );

        $this->newLine();
        $this->info('✅ Enrichissement terminé.');

        return self::SUCCESS;
    }

    /**
     * Dépoisonne les lignes marquées « enrichies » alors que `sirene_raw` contient une réponse
     * d'erreur de l'API (429 rate-limit, 5xx…). Ces lignes ne seraient jamais retentées puisque
     * `enriched_at` est renseigné — d'où le NAF à 16,6 % sur 2022-2023 malgré 100 % d'`enriched_at`.
     *
     * Le garde-fou de BodaccScanService::enrichWithSirene() empêche désormais d'en recréer.
     *
     * @param int|null $year  Année ciblée, ou null pour toutes
     */
    private function resetErroredRows(?int $year, bool $dryRun): int
    {
        $this->info('🧹 Recherche des lignes contenant une réponse d\'erreur API…');
        $this->info('   Périmètre : ' . ($year !== null ? "année {$year}" : 'toutes les années'));
        $this->newLine();

        // Une réponse SIRENE valide n'a pas de clé `http_status_code` — sa présence signe un
        // payload d'erreur stocké par erreur.
        $query = BodaccScan::whereNotNull('sirene_raw')
            ->whereRaw("JSON_EXTRACT(sirene_raw, '$.http_status_code') IS NOT NULL");

        if ($year !== null) {
            $query->where('scan_year', $year);
        }

        $rows   = (clone $query)->count();
        $sirens = (clone $query)->distinct()->count('siren');

        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['Lignes empoisonnées', number_format($rows)],
                ['SIREN distincts à rejouer', number_format($sirens)],
            ]
        );

        if ($rows === 0) {
            $this->info('✅ Aucune ligne à corriger.');
            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->warn('⚠️  Mode --dry-run : aucune modification effectuée.');
            $this->info('   Relancer sans --dry-run pour remettre ces lignes en file d\'enrichissement.');
            return self::SUCCESS;
        }

        // Update par lots : un UPDATE unique sur ~240k lignes tient trop longtemps le verrou.
        $reset = 0;
        $bar   = $this->output->createProgressBar($rows);
        $bar->start();

        do {
            $affected = (clone $query)->limit(5000)->update([
                'enriched_at' => null,
                'sirene_raw'  => null,
            ]);

            $reset += $affected;
            $bar->advance($affected);

            DB::reconnect();
        } while ($affected > 0);

        $bar->finish();
        $this->newLine(2);

        $this->info("✅ {$reset} lignes remises en file d'enrichissement.");
        $this->info('   Les crons `bodacc:enrich-sirene --year=…` les reprendront progressivement.');

        return self::SUCCESS;
    }
}
