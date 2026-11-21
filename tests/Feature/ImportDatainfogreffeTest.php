<?php

namespace Tests\Feature;

use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Mockery;
use Tests\TestCase;

/**
 * Fige ce que `datainfogreffe:import-chiffres-cles` écrit dans `financial_data` depuis un CSV, et
 * ce qui arrive quand INPI et DataInfogreffe donnent le même exercice, avant que D2 (#193) ne le
 * corrige. `inpi:import-comptes` écrit son fichier de reprise `storage/app/inpi_import_progress.txt`
 * hors dry-run : le test le rétablit tel qu'il était.
 */
class ImportDatainfogreffeTest extends TestCase
{
    use RefreshDatabase;

    private const FICHIER_REPRISE_INPI = 'app/inpi_import_progress.txt';

    /** CSV d'un millésime, réduit aux colonnes que lit `ImportDatainfogreffeChiffresClesCommand`. */
    private function csv(string $siren, string $cloture, string $ca, string $resultat, string $effectif): string
    {
        $lignes = [
            'Siren;Millesime 1;Date de cloture exercice 1;CA 1;Résultat 1;Effectif 1',
            implode(';', [$siren, substr($cloture, 0, 4), $cloture, $ca, $resultat, $effectif]),
        ];

        return implode("\n", $lignes)."\n";
    }

    /** Entrée du stock RNE, réduite aux clés que lit `ImportInpiComptesCommand`. */
    private function entreeInpi(string $siren, string $cloture, array $liasses): array
    {
        return [
            'siren' => $siren,
            'typeBilan' => 'C',
            'bilanSaisi' => [
                'bilan' => [
                    'identite' => ['dateClotureExercice' => $cloture],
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

    /**
     * Lance la commande sur un dossier temporaire qui ne contient que `$fichier`.
     *
     * @param  array<string, bool>  $options
     */
    private function lancer(string $commande, string $fichier, string $contenu, array $options = []): void
    {
        $dossier = storage_path('app/datainfogreffe_test_'.uniqid());
        File::makeDirectory($dossier);
        file_put_contents($dossier.'/'.$fichier, $contenu);

        // Les deux commandes appellent `DB::reconnect()` après chaque fichier : la connexion neuve
        // abandonne la transaction de `RefreshDatabase`, et avec elle la société et la ligne importée.
        $db = DB::getFacadeRoot();
        DB::swap(Mockery::mock($db)->shouldReceive('reconnect')->getMock());

        try {
            $this->artisan($commande, ['--dir' => $dossier, ...$options])
                ->assertSuccessful();
        } finally {
            DB::swap($db);
            File::deleteDirectory($dossier);
        }
    }

    private function importerInpi(array $entrees): void
    {
        $reprise = storage_path(self::FICHIER_REPRISE_INPI);
        $repriseAvant = file_exists($reprise) ? file_get_contents($reprise) : null;

        try {
            $this->lancer('inpi:import-comptes', 'stock_0001.json', json_encode($entrees));
        } finally {
            if ($repriseAvant === null) {
                @unlink($reprise);
            } else {
                file_put_contents($reprise, $repriseAvant);
            }
        }
    }

    public function test_l_import_ecrit_le_chiffre_d_affaires_du_csv(): void
    {
        $company = Company::factory()->create();

        $this->lancer(
            'datainfogreffe:import-chiffres-cles',
            'chiffres_cles.csv',
            $this->csv($company->siren, '2023-12-31', '250000', '12000', '8'),
        );

        $ligne = DB::table('financial_data')->where('company_id', $company->id)->sole();

        $this->assertSame(250000, $ligne->revenue);
        $this->assertSame(12000, $ligne->profit);
        $this->assertSame(8, $ligne->employees);
        $this->assertSame(2023, $ligne->fiscal_year);
        $this->assertSame('2023-12-31', $ligne->fiscal_year_end);
        $this->assertSame('datainfogreffe', $ligne->source);
    }

    public function test_la_mise_a_jour_des_entreprises_n_ecrit_que_les_effectifs(): void
    {
        $company = Company::factory()->create(['naf_code' => '47.11Z', 'effectifs' => 0]);
        $contenu = implode("\n", [
            'Siren;Code APE;Millesime 1;Date de cloture exercice 1;CA 1;Résultat 1;Effectif 1',
            implode(';', [$company->siren, '6420Z', '2023', '2023-12-31', '250000', '12000', '8']),
        ])."\n";

        $this->lancer('datainfogreffe:import-chiffres-cles', 'chiffres_cles.csv', $contenu, ['--update-companies' => true]);

        // Le NAF appartient au domaine de l'identité (ADR-013).
        $company->refresh();
        $this->assertSame('47.11Z', $company->naf_code);
        $this->assertSame(8, $company->effectifs);
    }

    public function test_deux_sources_du_meme_exercice_s_ecrasent_aujourd_hui(): void
    {
        $company = Company::factory()->create();

        $this->importerInpi([$this->entreeInpi($company->siren, '2023-12-31', [
            'EE' => '000000100000',
            'HN' => '000000005000',
            'DL' => '000000300000',
        ])]);

        $this->lancer(
            'datainfogreffe:import-chiffres-cles',
            'chiffres_cles.csv',
            $this->csv($company->siren, '2023-12-31', '250000', '12000', '8'),
        );

        $ligne = DB::table('financial_data')->where('company_id', $company->id)->sole();

        // Défaut corrigé par D2 (#193). L'index unique `(company_id, fiscal_year_end)` fait d'un
        // `upsert` sur `(company_id, fiscal_year, source)` un écrasement de la ligne INPI, sans
        // toucher à `source`.
        $this->assertSame(250000, $ligne->revenue);
        $this->assertSame(12000, $ligne->profit);
        $this->assertSame('inpi', $ligne->source);
    }
}
