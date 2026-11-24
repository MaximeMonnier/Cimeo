<?php

namespace App\Console\Commands;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Models\Company;
use App\Services\AnnuaireEntreprisesService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class EnrichFromAnnuaireCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'enrich:annuaire
                            {--limit= : Nombre maximum d\'entreprises à enrichir}
                            {--siren= : SIREN spécifique à enrichir}
                            {--force : Forcer le ré-enrichissement même si déjà fait}
                            {--missing-officers : Cibler les entreprises sans aucun dirigeant enregistré}
                            {--missing-naf : Cibler les entreprises sans code NAF}
                            {--missing-address : Cibler les entreprises sans adresse}
                            {--targets-only : Limiter aux entreprises cibles M&A (is_target = true)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Enrichit les données des entreprises via l\'API Annuaire Entreprises (data.gouv.fr)';

    /**
     * Execute the console command.
     */
    public function handle(AnnuaireEntreprisesService $service): int
    {
        $this->info('🚀 Démarrage de l\'enrichissement Annuaire Entreprises');

        // Déterminer quelles entreprises enrichir
        $query = Company::query()
            ->whereNotNull('siren')
            ->where('siren', '!=', '');

        if ($siren = $this->option('siren')) {
            // SIREN spécifique
            $query->where('siren', $siren);
            $this->info("Enrichissement du SIREN : {$siren}");
        } elseif ($this->option('missing-officers')) {
            // Toutes les entreprises sans aucun dirigeant (toutes, pas seulement is_target)
            $query->whereDoesntHave('officers');
            $this->info('Critères : toutes entreprises sans dirigeant enregistré');
        } elseif ($this->option('missing-naf')) {
            // Toutes les entreprises sans code NAF
            $query->where(function ($q) {
                $q->whereNull('naf_code')->orWhere('naf_code', '');
            });
            $this->info('Critères : toutes entreprises sans code NAF');
        } elseif ($this->option('missing-address')) {
            // Toutes les entreprises sans adresse
            $query->where(function ($q) {
                $q->whereNull('address')->orWhere('address', '');
            });
            $this->info('Critères : toutes entreprises sans adresse');
        } else {
            // Toutes les entreprises non encore enrichies
            if (! $this->option('force')) {
                // Exclure les entreprises déjà enrichies (avec enrichment_logs source=annuaire)
                $query->whereDoesntHave('enrichmentLogs', function ($q) {
                    $q->where('source_type', 'annuaire')
                        ->where('status', 'success');
                });
            }

            $this->info('Critères : '.($this->option('force') ? 'Toutes (force)' : 'Non enrichies uniquement'));
        }

        // Filtre additionnel composable avec tous les modes ci-dessus : restreindre aux cibles M&A.
        // Cas d'usage : récupérer rapidement le code postal des reprises non localisées sur la carte
        // (`--missing-address --targets-only`) sans traiter les ~184k vendeurs sans adresse.
        if ($this->option('targets-only')) {
            $query->where('is_target', true);
            $this->info('Filtre : entreprises cibles M&A uniquement (is_target = true)');
        }

        // Compter le total sans charger en mémoire
        $total = $query->count();

        // Appliquer la limite APRÈS le count si nécessaire
        if ($limit = $this->option('limit')) {
            $total = min($total, (int) $limit);
            $query->limit((int) $limit);
            $this->info("Limite : {$limit} entreprises");
        }

        if ($total === 0) {
            $this->info('✅ Aucune entreprise à enrichir');

            return self::SUCCESS;
        }

        $this->info("📊 {$total} entreprise(s) à enrichir");
        $this->newLine();

        // Barre de progression
        $bar = $this->output->createProgressBar($total);
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% %message%');
        $bar->setMessage('Démarrage...');
        $bar->start();

        $stats = [
            'success' => 0,
            'failed' => 0,
            'total' => $total,
        ];

        // Utiliser chunk() pour éviter les problèmes de mémoire ; la porte tient la limite de débit.
        try {
            $query->chunk(100, function ($companies) use ($service, $bar, &$stats) {
                DB::reconnect(); // Évite les timeouts MySQL sur les batchs longs
                foreach ($companies as $company) {
                    $bar->setMessage("SIREN {$company->siren}");

                    if ($service->enrichCompany($company)) {
                        $stats['success']++;
                    } else {
                        $stats['failed']++;
                    }

                    $bar->advance();
                }
            });
        } catch (EchecAppelExterne $echec) {
            $stats['failed']++;
            $this->newLine(2);
            $this->error("Arrêt : {$echec->getMessage()}, après {$stats['success']} succès et {$stats['failed']} échec(s).");

            return self::FAILURE;
        }

        $bar->setMessage('Terminé');
        $bar->finish();
        $this->newLine(2);

        // Affichage des statistiques
        $this->info('📈 Résultats :');
        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['Total traité', $stats['total']],
                ['Succès', "<fg=green>{$stats['success']}</>"],
                ['Échecs', $stats['failed'] > 0 ? "<fg=red>{$stats['failed']}</>" : $stats['failed']],
                ['Taux de succès', round(($stats['success'] / $stats['total']) * 100, 2).'%'],
            ]
        );

        $this->newLine();
        $this->info('✅ Enrichissement terminé');

        return self::SUCCESS;
    }
}
