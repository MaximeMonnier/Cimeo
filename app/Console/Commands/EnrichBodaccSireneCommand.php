<?php

namespace App\Console\Commands;

use App\Models\BodaccScan;
use App\Services\BodaccScanService;
use Illuminate\Console\Command;

/**
 * Enrichit les enregistrements bodacc_scan non enrichis via l'API INSEE (SIRENE).
 *
 * Idempotent : ignore les SIREN déjà enrichis (enriched_at non null).
 * Indépendant du scan : peut être lancé à tout moment après un scan.
 *
 * Usage :
 *   php artisan bodacc:enrich-sirene              (2025 par défaut)
 *   php artisan bodacc:enrich-sirene --year=2024
 *   php artisan bodacc:enrich-sirene --year=2024 --limit=1000 --delay=500
 *   php artisan bodacc:enrich-sirene --siren=123456789
 */
class EnrichBodaccSireneCommand extends Command
{
    protected $signature = 'bodacc:enrich-sirene
                            {--year=2025    : Année des enregistrements à enrichir}
                            {--offset=0     : Point de départ dans la liste des SIREN non enrichis}
                            {--limit=       : Nombre maximum de SIREN à enrichir (défaut : tous)}
                            {--delay=200    : Délai entre chaque appel INSEE en millisecondes}
                            {--siren=       : SIREN spécifique à enrichir}';

    protected $description = 'Enrichit les enregistrements BODACC non enrichis via l\'API INSEE (SIRENE)';

    public function handle(BodaccScanService $service): int
    {
        $year   = (int) $this->option('year');
        $delay  = max(100, (int) $this->option('delay'));
        $offset = max(0, (int) $this->option('offset'));
        $siren  = $this->option('siren');

        if ($siren) {
            $this->info("Enrichissement du SIREN : {$siren}");
            $service->enrichWithSirene($siren, $year);
            $this->info('✅ Terminé');
            return self::SUCCESS;
        }

        $this->info("📅 Année ciblée : {$year}");

        // Récupère les SIREN distincts non enrichis pour l'année donnée
        $query = BodaccScan::where('scan_year', $year)
            ->whereNull('enriched_at')
            ->select('siren')
            ->distinct()
            ->orderBy('siren');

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

        $sirens = $query->pluck('siren');

        foreach ($sirens as $siren) {
            $bar->setMessage("SIREN {$siren}");

            $beforeCount = BodaccScan::where('scan_year', $year)->where('siren', $siren)->whereNotNull('enriched_at')->count();
            $service->enrichWithSirene($siren, $year);
            $afterCount  = BodaccScan::where('scan_year', $year)->where('siren', $siren)->whereNotNull('enriched_at')->count();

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

        $this->info('📈 Résultats :');
        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['Année',          $year],
                ['SIREN traités',  $total],
                ['Enrichis',       "<fg=green>{$success}</>"],
                ['Échecs/ignorés', $failed > 0 ? "<fg=red>{$failed}</>" : $failed],
                ['Total enrichis en base', BodaccScan::where('scan_year', $year)->whereNotNull('enriched_at')->count()],
            ]
        );

        $this->newLine();
        $this->info('✅ Enrichissement terminé.');

        return self::SUCCESS;
    }
}
