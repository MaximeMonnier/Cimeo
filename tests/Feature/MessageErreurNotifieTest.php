<?php

namespace Tests\Feature;

use App\Models\CronRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Le message d'erreur recopié dans le récapitulatif (`monitor:cron-digest`) part sur un canal ntfy
 * sans authentification : ni jeton d'appel, ni requête SQL avec ses valeurs n'y passent (#376).
 */
class MessageErreurNotifieTest extends TestCase
{
    use RefreshDatabase;

    private const JETON = 'jeton-secret-123';

    private const ERREUR_RESEAU = 'cURL error 28: Operation timed out for https://api.pappers.fr/v2/entreprise?api_token='
        .self::JETON.'&siren=552100554';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-01-15 18:00:00');
    }

    private function recapitulatif(string $statut, string $erreur): string
    {
        CronRun::create([
            'command' => 'tache:test',
            'status' => $statut,
            'ran_at' => '2026-01-15 13:30:00',
            'erreur' => $erreur,
        ]);

        $this->assertSame(0, Artisan::call('monitor:cron-digest', ['--dry-run' => true]));

        return Artisan::output();
    }

    public function test_un_echec_qui_cite_une_url_a_jeton_n_envoie_pas_le_jeton(): void
    {
        $sortie = $this->recapitulatif('failed', self::ERREUR_RESEAU);

        $this->assertStringNotContainsString(self::JETON, $sortie);
        $this->assertStringContainsString(
            'tache:test (14:30) : cURL error 28: Operation timed out for https://api.pappers.fr/v2/entreprise?[masqué]',
            $sortie,
        );
    }

    public function test_une_tache_non_lancee_qui_cite_une_url_a_identifiants_ne_les_envoie_pas(): void
    {
        $sortie = $this->recapitulatif('ignored', 'source injoignable : https://admin:'.self::JETON.'@exemple.fr/flux?cle='.self::JETON);

        $this->assertStringNotContainsString(self::JETON, $sortie);
        $this->assertStringContainsString('tache:test (source injoignable : https://[masqué]@exemple.fr/flux?[masqué])', $sortie);
    }

    public function test_une_erreur_sql_garde_sa_cause_et_perd_la_requete_et_ses_valeurs(): void
    {
        $sortie = $this->recapitulatif(
            'failed',
            'SQLSTATE[23000]: Integrity constraint violation (Connection: mysql, Host: db, Port: 3306, Database: laravel, '
                ."SQL: insert into companies (siren, nom) values (552100554, 'Dupont'))",
        );

        $this->assertStringNotContainsString('Dupont', $sortie);
        $this->assertStringNotContainsString('Host: db', $sortie);
        $this->assertStringContainsString('tache:test (14:30) : SQLSTATE[23000]: Integrity constraint violation (requête SQL masquée)', $sortie);
    }

    public function test_le_masque_d_une_url_garde_la_ponctuation_qui_la_suit(): void
    {
        $sortie = $this->recapitulatif('failed', 'Erreur (voir https://exemple.fr/a?cle='.self::JETON.'), puis abandon');

        $this->assertStringNotContainsString(self::JETON, $sortie);
        $this->assertStringContainsString('tache:test (14:30) : Erreur (voir https://exemple.fr/a?[masqué]), puis abandon', $sortie);
    }

    public function test_une_virgule_dans_les_parametres_n_arrete_pas_le_masque(): void
    {
        $sortie = $this->recapitulatif('failed', 'Refus de https://api.exemple.fr/v1?fields=a,b&api_token='.self::JETON.'.');

        $this->assertStringNotContainsString(self::JETON, $sortie);
        $this->assertStringContainsString('tache:test (14:30) : Refus de https://api.exemple.fr/v1?[masqué].', $sortie);
    }

    public function test_un_arobase_dans_les_parametres_d_une_url_sans_chemin_n_arrete_pas_le_masque(): void
    {
        $sortie = $this->recapitulatif('failed', 'Refus de https://api.exemple.fr?email=jean@dupont.fr&token='.self::JETON);

        $this->assertStringNotContainsString(self::JETON, $sortie);
        $this->assertStringContainsString('tache:test (14:30) : Refus de https://api.exemple.fr?[masqué]', $sortie);
    }

    public function test_un_message_ordinaire_reste_lisible(): void
    {
        $sortie = $this->recapitulatif('failed', 'Connexion perdue (voir https://curl.se/libcurl/c/libcurl-errors.html)');

        $this->assertStringContainsString(
            'tache:test (14:30) : Connexion perdue (voir https://curl.se/libcurl/c/libcurl-errors.html)',
            $sortie,
        );
    }
}
