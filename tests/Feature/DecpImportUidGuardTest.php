<?php

namespace Tests\Feature;

use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * `public_contracts.uid` est un `varchar(100)`, et la source DECP publie une poignée
 * d'identifiants corrompus allant jusqu'à 332 caractères (`DBL_MAX` déroulé en entier).
 * Sans garde, l'upsert levait `1406 Data too long` et interrompait l'import à 83 % du
 * fichier — les 17 % restants n'étaient jamais lus. Cf. CLAUDE.md §8.5.
 */
class DecpImportUidGuardTest extends TestCase
{
    use RefreshDatabase;

    private const UID_CORROMPU = '42209768300037179769313486231570' . '0000000000000000000000000000000000000000000000000000000000000000000000000000';

    private function csv(string $siren, array $uids): string
    {
        $chemin = storage_path('app/decp_test_' . uniqid() . '.csv');
        $lignes = ['uid,acheteur_id,titulaire_id,objet,montant,dureeMois,dateNotification,modification'];

        foreach ($uids as $uid) {
            $lignes[] = "{$uid},21750001600019,{$siren}00012,Travaux,50000,12,2025-01-15,0";
        }

        file_put_contents($chemin, implode("\n", $lignes) . "\n");

        return $chemin;
    }

    /** @test */
    public function test_un_uid_trop_long_est_ecarte_et_l_import_va_jusqu_au_bout(): void
    {
        $company = Company::factory()->create();
        $chemin  = $this->csv($company->siren, ['UID-VALIDE-1', self::UID_CORROMPU, 'UID-VALIDE-2']);

        try {
            $this->artisan('decp:import', ['--file' => $chemin, '--force' => true])
                ->assertSuccessful();
        } finally {
            @unlink($chemin);
        }

        // Les deux lignes saines sont passées : l'import n'a pas été interrompu par la troisième.
        $uids = DB::table('public_contracts')->pluck('uid')->all();

        $this->assertEqualsCanonicalizing(['UID-VALIDE-1', 'UID-VALIDE-2'], $uids);
    }

    /** @test */
    public function test_un_uid_de_100_caracteres_reste_accepte(): void
    {
        $company = Company::factory()->create();
        $limite  = str_repeat('A', 100);
        $chemin  = $this->csv($company->siren, [$limite]);

        try {
            $this->artisan('decp:import', ['--file' => $chemin, '--force' => true])
                ->assertSuccessful();
        } finally {
            @unlink($chemin);
        }

        $this->assertSame(1, DB::table('public_contracts')->where('uid', $limite)->count());
    }
}
