<?php

namespace Tests\Feature;

use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Mockery;
use Tests\TestCase;

/**
 * Fige ce que `inpi:import-comptes` écrit dans `financial_data` depuis un fichier `stock_*.json`,
 * avant que D2 (#193) ne corrige les codes de liasse lus. La commande écrit son fichier de reprise
 * `storage/app/inpi_import_progress.txt` hors dry-run : chaque test le rétablit tel qu'il était.
 */
class ImportInpiComptesTest extends TestCase
{
    use RefreshDatabase;

    private const FICHIER_REPRISE = 'app/inpi_import_progress.txt';

    /** Entrée du stock RNE, réduite aux clés que lit `ImportInpiComptesCommand`. */
    private function entree(string $siren, array $liasses): array
    {
        return [
            'siren' => $siren,
            'typeBilan' => 'C',
            'bilanSaisi' => [
                'bilan' => [
                    'identite' => ['dateClotureExercice' => '2023-12-31'],
                    'detail' => [
                        'pages' => [
                            ['liasses' => array_map(
                                fn (string $code, string $m1) => ['code' => $code, 'm1' => $m1],
                                array_keys($liasses),
                                $liasses,
                            )],
                        ],
                    ],
                ],
            ],
        ];
    }

    private function importer(array $entrees): void
    {
        $dossier = storage_path('app/inpi_test_'.uniqid());
        $reprise = storage_path(self::FICHIER_REPRISE);
        $repriseAvant = file_exists($reprise) ? file_get_contents($reprise) : null;

        File::makeDirectory($dossier);
        file_put_contents($dossier.'/stock_0001.json', json_encode($entrees));

        // La commande appelle `DB::reconnect()` après chaque fichier : la connexion neuve abandonne
        // la transaction de `RefreshDatabase`, et avec elle la société et la ligne importée.
        $db = DB::getFacadeRoot();
        DB::swap(Mockery::mock($db)->shouldReceive('reconnect')->getMock());

        try {
            $this->artisan('inpi:import-comptes', ['--dir' => $dossier])
                ->assertSuccessful();
        } finally {
            DB::swap($db);
            File::deleteDirectory($dossier);

            if ($repriseAvant === null) {
                @unlink($reprise);
            } else {
                file_put_contents($reprise, $repriseAvant);
            }
        }
    }

    public function test_le_chiffre_d_affaires_vient_aujourd_hui_du_code_ee(): void
    {
        $company = Company::factory()->create();

        $this->importer([$this->entree($company->siren, [
            'EE' => '000000250000',
            'FL' => '000000180000',
            'HN' => '000000012000',
            'DL' => '000000300000',
            'DI' => '000000090000',
        ])]);

        $ligne = DB::table('financial_data')->where('company_id', $company->id)->sole();

        // Défaut corrigé par D2 (#193).
        $this->assertSame(250000, $ligne->revenue);
        $this->assertSame(12000, $ligne->profit);
        $this->assertSame(300000, $ligne->total_assets);
        $this->assertSame(90000, $ligne->equity);
        $this->assertSame(2023, $ligne->fiscal_year);
        $this->assertSame('2023-12-31', $ligne->fiscal_year_end);
        $this->assertSame('inpi', $ligne->source);
    }

    public function test_un_siren_absent_de_companies_est_ignore(): void
    {
        $company = Company::factory()->create();
        $liasses = [
            'EE' => '000000250000',
            'HN' => '000000012000',
            'DL' => '000000300000',
        ];

        // L'entrée connue qui suit prouve que le fichier a été lu jusqu'au bout : la commande
        // attrape toute erreur d'un fichier et rend quand même un succès.
        $this->importer([
            $this->entree('000000001', $liasses),
            $this->entree($company->siren, $liasses),
        ]);

        $this->assertSame([$company->id], DB::table('financial_data')->pluck('company_id')->all());
    }
}
