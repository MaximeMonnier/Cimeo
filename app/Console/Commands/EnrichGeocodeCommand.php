<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\BanGeocoderService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class EnrichGeocodeCommand extends Command
{
    protected $signature = 'enrich:geocode
                            {--limit=500 : Nombre maximum d\'entreprises à géocoder}
                            {--force : Re-géocoder même si latitude/longitude déjà présents}';

    protected $description = 'Géocode les adresses des entreprises via l\'API BAN (Base Adresse Nationale)';

    public function handle(BanGeocoderService $service): int
    {
        $this->info('🗺️  Démarrage du géocodage via l\'API BAN');

        $limit = (int) $this->option('limit');
        $force = (bool) $this->option('force');

        $query = Company::query()
            ->whereNotNull('address')
            ->where('address', '!=', '')
            ->whereNotNull('postal_code')
            ->where('postal_code', '!=', '');

        if (!$force) {
            $query->whereNull('latitude');
        }

        $total = min($query->count(), $limit);

        if ($total === 0) {
            $this->info('✅ Aucune entreprise à géocoder');
            return self::SUCCESS;
        }

        $this->info("📊 {$total} entreprise(s) à géocoder" . ($force ? ' (mode force)' : ''));
        $this->newLine();

        $bar = $this->output->createProgressBar($total);
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% %message%');
        $bar->setMessage('Démarrage...');
        $bar->start();

        $stats = ['success' => 0, 'failed' => 0, 'total' => $total];
        $processed = 0;

        $query->limit($limit)->chunk(100, function ($companies) use ($service, $bar, &$stats, &$processed, $total) {
            DB::reconnect();

            foreach ($companies as $company) {
                if ($processed >= $total) {
                    return false; // Stop chunking
                }

                $bar->setMessage("SIREN {$company->siren}");

                if ($service->enrichCompany($company)) {
                    $stats['success']++;
                } else {
                    $stats['failed']++;
                }

                $bar->advance();
                $processed++;

                // 100ms entre requêtes
                usleep(100000);
            }
        });

        $bar->setMessage('Terminé');
        $bar->finish();
        $this->newLine(2);

        $this->info('📈 Résultats :');
        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['Total traité', $stats['total']],
                ['Succès', "<fg=green>{$stats['success']}</>"],
                ['Échecs', $stats['failed'] > 0 ? "<fg=red>{$stats['failed']}</>" : $stats['failed']],
                ['Taux de succès', $stats['total'] > 0 ? round(($stats['success'] / $stats['total']) * 100, 2) . '%' : 'N/A'],
            ]
        );

        $this->newLine();
        $this->info('✅ Géocodage terminé');

        return self::SUCCESS;
    }
}
