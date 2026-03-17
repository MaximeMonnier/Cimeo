<?php

namespace App\Console\Commands;

use App\Models\Company;
use Illuminate\Console\Command;

class PurgeDeletedCompaniesCommand extends Command
{
    protected $signature = 'companies:purge
                            {--days=90 : Supprimer définitivement les entreprises soft-deleted depuis plus de N jours}
                            {--dry-run : Affiche le nombre d\'entreprises concernées sans les supprimer}';

    protected $description = 'Supprime définitivement les entreprises soft-deleted depuis plus de N jours';

    public function handle(): int
    {
        $days = (int) $this->option('days');

        if ($days <= 0) {
            $this->error("La valeur de --days doit être un entier positif (reçu : {$days}).");
            return Command::FAILURE;
        }

        $dryRun    = $this->option('dry-run');
        $threshold = now()->subDays($days);

        $query = Company::onlyTrashed()->where('deleted_at', '<', $threshold);
        $count = $query->count();

        if ($dryRun) {
            $this->info("{$count} entreprise(s) seraient définitivement supprimées (soft-deleted depuis plus de {$days} jours).");
            return Command::SUCCESS;
        }

        if ($count === 0) {
            $this->info("Aucune entreprise soft-deleted depuis plus de {$days} jours.");
            return Command::SUCCESS;
        }

        $query->each(function (Company $company) {
            $company->forceDelete();
        });

        $this->info("{$count} entreprise(s) définitivement supprimées (soft-deleted depuis plus de {$days} jours).");

        return Command::SUCCESS;
    }
}
