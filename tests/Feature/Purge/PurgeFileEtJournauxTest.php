<?php

namespace Tests\Feature\Purge;

use App\Models\CronRun;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Purge hebdomadaire de `cron_runs` (journaux de plus de trois mois), par `model:prune` et
 * `CronRun::prunable()`.
 */
class PurgeFileEtJournauxTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_purge_retire_les_journaux_de_plus_de_trois_mois(): void
    {
        $ancien = CronRun::create(['command' => 'taches:enchainer procedures', 'status' => 'success', 'ran_at' => now()->subMonths(4)]);
        $recent = CronRun::create(['command' => 'taches:enchainer procedures', 'status' => 'success', 'ran_at' => now()->subMonth()]);

        $this->artisan('model:prune', ['--model' => [CronRun::class]])->assertSuccessful();

        $this->assertSame([$recent->id], CronRun::pluck('id')->all());
        $this->assertNull(CronRun::find($ancien->id));
    }

    public function test_la_purge_des_journaux_est_planifiee_une_seule_fois(): void
    {
        // Le planning de `bootstrap/app.php` ne s'enregistre qu'au démarrage d'Artisan.
        $this->artisan('schedule:list')->assertSuccessful();

        $commandes = collect(app(Schedule::class)->events())
            ->map(fn (Event $event) => (string) $event->command)
            ->filter(fn (string $commande) => str_contains($commande, 'model:prune'))
            ->values();

        $this->assertCount(1, $commandes);
        $this->assertStringContainsString(CronRun::class, $commandes[0]);
    }
}
