<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\Scoring\OpportunityScorer;
use App\Support\CacheKeys;
use App\Support\NiveauOpportunite;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CalculateOpportunityScoresCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'scoring:calculate
                            {--limit= : Limiter le nombre d\'entreprises à traiter}
                            {--force : Recalculer même si le score existe déjà}
                            {--min-id= : Commencer à partir d\'un ID spécifique}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Calcule les scores d\'opportunité M&A pour les entreprises cibles';

    /**
     * Execute the console command.
     */
    public function handle(OpportunityScorer $scorer): int
    {
        $this->info('🎯 Calcul des scores d\'opportunité M&A...');
        $this->newLine();

        // Construction de la requête
        $query = Company::query()
            ->where('is_target', true)
            ->with([
                'difficultyReasons',
                'procedureTimeline',
                'financialData',
            ]);

        // Filtrer par ID minimum si spécifié
        if ($minId = $this->option('min-id')) {
            $query->where('id', '>=', $minId);
        }

        // Si pas --force, exclure celles déjà calculées
        if (!$this->option('force')) {
            $query->doesntHave('opportunityScore');
        }

        // Stocker la limite séparément — chunk() est incompatible avec ->limit()
        $limit = $this->option('limit') ? (int) $this->option('limit') : null;

        $total = (clone $query)->count();
        if ($limit !== null) {
            $total = min($total, $limit);
        }

        if ($total === 0) {
            $this->warn('Aucune entreprise à traiter.');
            return self::SUCCESS;
        }

        $this->info("Entreprises à traiter : {$total}");
        $this->newLine();

        // Statistiques
        $stats = [
            'processed' => 0,
            'excellent' => 0,
            'good' => 0,
            'medium' => 0,
            'low' => 0,
            'high_confidence' => 0,
            'medium_confidence' => 0,
            'low_confidence' => 0,
            'errors' => 0,
        ];

        // Barre de progression
        $bar = $this->output->createProgressBar($total);
        $bar->setFormat('very_verbose');

        $query->chunk(200, function ($companies) use ($scorer, &$stats, $bar, $limit) {
            foreach ($companies as $company) {
                // Arrêter si la limite est atteinte
                if ($limit !== null && ($stats['processed'] + $stats['errors']) >= $limit) {
                    return false;
                }

                try {
                    // Calculer le score
                    $opportunityScore = $scorer->score($company);

                    // Sauvegarder en base
                    $company->opportunityScore()->updateOrCreate(
                        ['company_id' => $company->id],
                        [
                            'score' => $opportunityScore->score,
                            'level' => $opportunityScore->level,
                            'confidence' => $opportunityScore->confidence,
                            'criteria_details' => $opportunityScore->criteria,
                            'recommendation' => $opportunityScore->recommendation,
                            'calculated_at' => now(),
                        ]
                    );

                    // Statistiques par niveau
                    $stats['processed']++;
                    $stats[$opportunityScore->level]++;
                    $stats["{$opportunityScore->confidence}_confidence"]++;

                } catch (\Throwable $e) {
                    $stats['errors']++;
                    $this->error("\nErreur pour {$company->name} (ID: {$company->id}): {$e->getMessage()}");
                }

                $bar->advance();
            }
        });

        $bar->finish();
        $this->newLine(2);

        foreach (CacheKeys::ALL_SCORE_DEPENDENT as $key) {
            Cache::forget($key);
        }

        // Affichage des statistiques
        $this->info('✅ Calcul terminé !');
        $this->newLine();

        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['Entreprises traitées', $stats['processed']],
                ['Erreurs', $stats['errors']],
                ['', ''],
                ['🌟 Excellent (' . NiveauOpportunite::plage('excellent') . ')', $stats['excellent'] . ' (' . $this->percentage($stats['excellent'], $stats['processed']) . ')'],
                ['✅ Good (' . NiveauOpportunite::plage('good') . ')', $stats['good'] . ' (' . $this->percentage($stats['good'], $stats['processed']) . ')'],
                ['⚠️  Medium (' . NiveauOpportunite::plage('medium') . ')', $stats['medium'] . ' (' . $this->percentage($stats['medium'], $stats['processed']) . ')'],
                ['❌ Low (' . NiveauOpportunite::plage('low') . ')', $stats['low'] . ' (' . $this->percentage($stats['low'], $stats['processed']) . ')'],
                ['', ''],
                ['Confiance élevée', $stats['high_confidence'] . ' (' . $this->percentage($stats['high_confidence'], $stats['processed']) . ')'],
                ['Confiance moyenne', $stats['medium_confidence'] . ' (' . $this->percentage($stats['medium_confidence'], $stats['processed']) . ')'],
                ['Confiance faible', $stats['low_confidence'] . ' (' . $this->percentage($stats['low_confidence'], $stats['processed']) . ')'],
            ]
        );

        // Top 5 opportunités
        $this->newLine();
        $this->info('🏆 Top 5 opportunités :');
        $this->newLine();

        $topOpportunities = app(\App\Repository\CompanyRepository::class)->getTopOpportunities(5);

        $this->table(
            ['Entreprise', 'Score', 'Niveau', 'Confiance'],
            $topOpportunities->map(fn($c) => [
                $c->name . ' (' . $c->city . ')',
                $c->opportunityScore->score . '/100',
                $c->opportunityScore->level_label,
                $c->opportunityScore->confidence_label,
            ])
        );

        return self::SUCCESS;
    }

    /**
     * Calcule un pourcentage
     */
    protected function percentage(int $value, int $total): string
    {
        if ($total === 0) {
            return '0%';
        }

        return round(($value / $total) * 100, 1) . '%';
    }
}
