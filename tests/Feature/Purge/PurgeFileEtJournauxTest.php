<?php

namespace Tests\Feature\Purge;

use App\Models\BodaccSyncQueue;
use App\Models\CronRun;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Purge hebdomadaire de `bodacc_sync_queue` (lignes `processed` de plus de trois mois) et de
 * `cron_runs` (journaux de plus de trois mois), par `model:prune` (ADR-003).
 */
class PurgeFileEtJournauxTest extends TestCase
{
    use RefreshDatabase;

    /** Ligne de file du scan donné ; rend son `id`. */
    private function ligneDeFile(int $scanId, string $siren, string $status, ?\DateTimeInterface $processedAt, \DateTimeInterface $createdAt): int
    {
        return DB::table('bodacc_sync_queue')->insertGetId([
            'scan_history_id' => $scanId,
            'siren' => $siren,
            'status' => $status,
            'processed_at' => $processedAt,
            'created_at' => $createdAt,
            'updated_at' => $processedAt ?? $createdAt,
        ]);
    }

    public function test_la_purge_retire_les_lignes_traitees_de_plus_de_trois_mois(): void
    {
        $scanId = DB::table('scan_histories')->insertGetId([
            'days_scanned' => 7,
            'sirens_detected' => 4,
            'companies_synced' => 2,
            'targets_identified' => 0,
            'errors' => 1,
            'duration' => 1.0,
            'started_at' => now()->subMonths(4),
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
        ]);

        $traiteeAncienne = $this->ligneDeFile($scanId, '100000001', 'processed', now()->subMonths(4), now()->subMonths(4));
        $traiteeRecente = $this->ligneDeFile($scanId, '100000002', 'processed', now()->subMonth(), now()->subMonth());
        $echouee = $this->ligneDeFile($scanId, '100000003', 'failed', now()->subMonths(4), now()->subMonths(4));
        $enAttente = $this->ligneDeFile($scanId, '100000004', 'pending', null, now()->subMonths(4));

        $this->artisan('model:prune', ['--model' => [BodaccSyncQueue::class]])->assertSuccessful();

        $restantes = DB::table('bodacc_sync_queue')->pluck('id')->all();

        $this->assertNotContains($traiteeAncienne, $restantes);
        $this->assertEqualsCanonicalizing([$traiteeRecente, $echouee, $enAttente], $restantes);
    }

    public function test_la_purge_retire_les_journaux_de_plus_de_trois_mois(): void
    {
        $ancien = CronRun::create(['command' => 'taches:enchainer procedures', 'status' => 'success', 'ran_at' => now()->subMonths(4)]);
        $recent = CronRun::create(['command' => 'taches:enchainer procedures', 'status' => 'success', 'ran_at' => now()->subMonth()]);

        $this->artisan('model:prune', ['--model' => [CronRun::class]])->assertSuccessful();

        $this->assertSame([$recent->id], CronRun::pluck('id')->all());
        $this->assertNull(CronRun::find($ancien->id));
    }

    public function test_la_purge_est_planifiee_une_seule_fois_pour_les_deux_tables(): void
    {
        // Le planning de `bootstrap/app.php` ne s'enregistre qu'au démarrage d'Artisan.
        $this->artisan('schedule:list')->assertSuccessful();

        $commandes = collect(app(Schedule::class)->events())
            ->map(fn (Event $event) => (string) $event->command)
            ->filter(fn (string $commande) => str_contains($commande, 'model:prune'))
            ->values();

        $this->assertCount(1, $commandes);
        $this->assertStringContainsString(BodaccSyncQueue::class, $commandes[0]);
        $this->assertStringContainsString(CronRun::class, $commandes[0]);
    }
}
