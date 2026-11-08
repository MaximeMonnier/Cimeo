<?php

namespace Tests\Feature;

use App\Models\CronRun;
use App\Services\NtfyService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * Récapitulatif quotidien des tâches planifiées (`monitor:cron-digest`, ADR-011, surveillance).
 * La date est en hiver : Paris = UTC+1.
 */
class CronDigestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-01-15 18:00:00');
    }

    private function passage(string $commande, string $statut, string $heure = '13:30:00', ?string $erreur = null): void
    {
        CronRun::create([
            'command' => $commande,
            'status' => $statut,
            'ran_at' => '2026-01-15 '.$heure,
            'erreur' => $erreur,
        ]);
    }

    /**
     * Sortie du mode à blanc. Le message part en une seule écriture : `expectsOutputToContain()`
     * n'y vérifierait qu'une attente, d'où la lecture du texte complet.
     */
    private function recapitulatif(): string
    {
        $this->assertSame(0, Artisan::call('monitor:cron-digest', ['--dry-run' => true]));

        return Artisan::output();
    }

    public function test_un_echec_s_affiche_a_l_heure_de_paris_avec_son_message(): void
    {
        $this->passage('tache:cassee', 'failed', '13:30:00', 'Connexion perdue');

        $sortie = $this->recapitulatif();

        $this->assertStringContainsString('Cimeo - Recap crons (24h, heure de Paris)', $sortie);
        $this->assertStringContainsString('🔴 ECHECS (1) : tache:cassee (14:30) : Connexion perdue', $sortie);
    }

    public function test_un_message_de_plus_de_120_caracteres_est_coupe(): void
    {
        $this->passage('tache:bavarde', 'failed', '13:30:00', str_repeat('x', 130));

        $sortie = $this->recapitulatif();

        $this->assertStringContainsString(') : '.str_repeat('x', 120).'…', $sortie);
        $this->assertStringNotContainsString(str_repeat('x', 121), $sortie);
    }

    public function test_une_tache_ignoree_figure_sous_non_lancees_jamais_sous_ok(): void
    {
        $this->passage('tache:ignoree', 'ignored', '13:30:00', 'dépendance en échec');

        $sortie = $this->recapitulatif();

        $this->assertMatchesRegularExpression('/^✅ OK \(0\)$/m', $sortie);
        $this->assertStringContainsString('⏭️ NON LANCEES (1) : tache:ignoree (dépendance en échec)', $sortie);
    }

    public function test_un_succes_et_un_echec_dans_les_24_h_comptent_comme_un_echec(): void
    {
        $this->passage('tache:mixte', 'failed', '10:00:00', 'Premier essai raté');
        $this->passage('tache:mixte', 'success', '12:00:00');

        $sortie = $this->recapitulatif();

        $this->assertMatchesRegularExpression('/^✅ OK \(0\)$/m', $sortie);
        $this->assertMatchesRegularExpression('/^🔴 ECHECS \(1\) : tache:mixte \(11:00\) : Premier essai raté$/m', $sortie);
    }

    public function test_plusieurs_echecs_montrent_l_heure_et_le_message_du_dernier(): void
    {
        $this->passage('tache:instable', 'failed', '12:00:00', 'Second échec');
        $this->passage('tache:instable', 'failed', '10:00:00', 'Premier échec');

        $this->assertMatchesRegularExpression('/^🔴 ECHECS \(1\) : tache:instable \(13:00\) : Second échec$/m', $this->recapitulatif());
    }

    public function test_un_echec_l_emporte_sur_une_tache_non_lancee(): void
    {
        $this->passage('tache:mixte', 'ignored', '12:00:00', 'dépendance en échec');
        $this->passage('tache:mixte', 'failed', '10:00:00', 'Connexion perdue');

        $sortie = $this->recapitulatif();

        $this->assertMatchesRegularExpression('/^🔴 ECHECS \(1\) : tache:mixte \(11:00\) : Connexion perdue$/m', $sortie);
        $this->assertStringNotContainsString('NON LANCEES', $sortie);
    }

    public function test_une_tache_non_lancee_et_reussie_reste_sous_non_lancees_avec_le_dernier_motif(): void
    {
        $this->passage('tache:mixte', 'ignored', '12:00:00', 'motif récent');
        $this->passage('tache:mixte', 'success', '11:00:00');
        $this->passage('tache:mixte', 'ignored', '10:00:00', 'motif ancien');

        $sortie = $this->recapitulatif();

        $this->assertMatchesRegularExpression('/^✅ OK \(0\)$/m', $sortie);
        $this->assertMatchesRegularExpression('/^⏭️ NON LANCEES \(1\) : tache:mixte \(motif récent\)$/m', $sortie);
    }

    public function test_une_reussite_reste_sous_ok(): void
    {
        $this->passage('tache:reussie', 'success');

        $sortie = $this->recapitulatif();

        $this->assertMatchesRegularExpression('/^✅ OK \(1\) : tache:reussie$/m', $sortie);
        $this->assertMatchesRegularExpression('/^🔴 ECHECS \(0\)$/m', $sortie);
    }

    public function test_un_passage_sans_erreur_s_affiche_sans_deux_points(): void
    {
        $this->passage('tache:muette', 'failed');

        $this->assertMatchesRegularExpression('/^🔴 ECHECS \(1\) : tache:muette \(\d\d:\d\d\)$/m', $this->recapitulatif());
    }

    public function test_le_mode_a_blanc_n_envoie_rien(): void
    {
        $this->passage('tache:reussie', 'success');

        $this->mock(NtfyService::class, function (MockInterface $ntfy): void {
            $ntfy->shouldNotReceive('send');
        });

        $this->recapitulatif();
    }

    public function test_une_tache_ignoree_declenche_l_alerte_de_l_envoi(): void
    {
        // Planning vide : les tâches réelles sans passage déclencheraient l'alerte à elles seules.
        $planning = Mockery::mock(Schedule::class, ['UTC'])->makePartial();
        $planning->shouldReceive('events')->andReturn([]);
        $this->instance(Schedule::class, $planning);

        $this->passage('tache:ignoree', 'ignored', '13:30:00', 'dépendance en échec');

        $this->mock(NtfyService::class, function (MockInterface $ntfy): void {
            $ntfy->shouldReceive('send')
                ->once()
                ->withArgs(fn (string $message, string $titre, array $tags): bool => $tags === ['rotating_light'])
                ->andReturn(true);
        });

        $this->assertSame(0, Artisan::call('monitor:cron-digest'));
    }

    public function test_seule_une_tache_attendue_sans_passage_compte_comme_non_executee(): void
    {
        $planning = app(Schedule::class);
        $planning->command('tache:absente')->everyMinute();
        $planning->command('tache:ignoree')->everyMinute();

        $this->passage('tache:ignoree', 'ignored', '13:30:00', 'dépendance en échec');

        $nonExecutees = Str::after($this->recapitulatif(), 'NON EXECUTES');

        $this->assertStringContainsString('tache:absente', $nonExecutees);
        $this->assertStringNotContainsString('tache:ignoree', $nonExecutees);
    }
}
