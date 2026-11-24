<?php

namespace App\Console\Commands;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Services\BanGeocoderService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Géocode la commune des annonces de cession (`listings`) via la BAN → latitude/longitude.
 *
 * Les entreprises des annonces ne sont quasiment jamais géocodées (ventes volontaires d'entreprises
 * saines, hors pipeline `enrich:geocode` qui priorise les is_target). Sans ça, les markers de la
 * carte d'accueil retombent tous sur la préfecture du département. On géocode donc la commune
 * (centroïde) — bien plus précis. Seules les annonces avec une commune sont concernées
 * (Transentreprise n'en a pas : titre = secteur/région).
 */
class GeocodeListingsCommand extends Command
{
    protected $signature = 'listings:geocode
                            {--limit=300 : Nombre maximum d\'annonces à géocoder}
                            {--force : Re-géocoder même si latitude/longitude déjà présents}
                            {--dry-run : Affiche sans écrire en BDD}';

    protected $description = 'Géocode les communes des annonces (listings) via la BAN → latitude/longitude';

    public function handle(BanGeocoderService $service): int
    {
        set_time_limit(0);

        $limit = (int) $this->option('limit');
        $force = (bool) $this->option('force');
        $dryRun = (bool) $this->option('dry-run');

        $query = DB::table('listings')
            ->where('is_active', true)
            ->whereNotNull('commune')
            ->where('commune', '!=', '');

        if (! $force) {
            $query->where(function ($q) {
                $q->whereNull('latitude')
                    ->orWhereNull('longitude');
            });
        }

        $rows = $query->orderByDesc('date_publication')->limit($limit)->get();

        if ($rows->isEmpty()) {
            $this->info('Aucune annonce à géocoder.');

            return self::SUCCESS;
        }

        $this->info("{$rows->count()} annonce(s) à géocoder".($dryRun ? ' [DRY-RUN]' : ''));

        $bar = $this->output->createProgressBar($rows->count());
        $bar->start();

        $stats = ['success' => 0, 'failed' => 0];
        $i = 0;

        // Une panne sort de la boucle : la BAN ne se rappelle pas pour les annonces suivantes.
        try {
            foreach ($rows as $row) {
                try {
                    if ((++$i % 100) === 0) {
                        DB::reconnect();
                    }

                    $coords = $service->geocodeCommune((string) $row->commune, $row->departement);

                    if ($coords === null) {
                        $stats['failed']++;
                    } else {
                        $stats['success']++;
                        if (! $dryRun) {
                            DB::table('listings')->where('id', $row->id)->update([
                                'latitude' => $coords['lat'],
                                'longitude' => $coords['lng'],
                                'geocoded_at' => now(),
                                'updated_at' => now(),
                            ]);
                        }
                    }
                } catch (\Throwable $e) {
                    EchecAppelExterne::arreterSurPanne($e);
                    report($e);
                    $stats['failed']++;
                }

                $bar->advance();
            }
        } catch (EchecAppelExterne $echec) {
            $bar->finish();
            $this->newLine(2);
            $this->error("Arrêt : {$echec->getMessage()}, après {$stats['success']} annonce(s) géocodée(s).");

            return self::FAILURE;
        }

        $bar->finish();
        $this->newLine(2);

        $this->table(['Métrique', 'Valeur'], [
            ['Géocodées', $stats['success']],
            ['Échecs',    $stats['failed']],
        ]);

        return self::SUCCESS;
    }
}
