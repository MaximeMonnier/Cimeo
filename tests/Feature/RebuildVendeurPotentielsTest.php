<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\FinancialData;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * Fige ce que `vendeur:rebuild-potentiels` écrit dans `vendeur_potentiels`, avec trois défauts
 * connus, avant que D2 (#193), D3 (#194) et D6 (#196) ne les corrigent, et les correctifs de #296
 * (nom coupé, jour seuil, table de travail supprimée sur échec). La commande fait du DDL
 * (`CREATE TABLE … LIKE`, `RENAME TABLE`), qui valide implicitement la transaction de
 * `RefreshDatabase` : le test vide donc les tables au démarrage, et à la fin par un rappel posé
 * dans `setUp()`.
 */
class RebuildVendeurPotentielsTest extends TestCase
{
    use DatabaseTruncation;

    protected function setUp(): void
    {
        parent::setUp();

        // Le trait ne vide qu'au démarrage : sans ce rappel, les lignes resteraient aux tests suivants.
        $this->beforeApplicationDestroyed(fn () => $this->truncateTablesForAllConnections());
    }

    /** Annonce BODACC publiée il y a un mois, sauf colonne donnée ; `scan_year` suit la date. */
    private function annonce(array $colonnes): void
    {
        $colonnes += [
            'type_annonce' => 'modification',
            'date_publication' => now()->subMonth()->toDateString(),
            'forme_juridique' => '5710',
            'code_naf' => '56.10A',
        ];

        DB::table('bodacc_scan')->insert($colonnes + [
            'scan_year' => Carbon::parse($colonnes['date_publication'])->year,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function reconstruire(): void
    {
        $this->artisan('vendeur:rebuild-potentiels')->assertSuccessful();
    }

    private function vendeur(string $siren): ?object
    {
        return DB::table('vendeur_potentiels')->where('siren', $siren)->first();
    }

    public function test_is_patrimonial_suit_aujourd_hui_le_plus_grand_chiffre_d_affaires(): void
    {
        $company = Company::factory()->create(['siren' => '100000001', 'effectifs' => 0]);

        foreach ([2022 => 80_000, 2024 => 0] as $annee => $ca) {
            FinancialData::factory()->create([
                'company_id' => $company->id,
                'fiscal_year' => $annee,
                'fiscal_year_end' => "{$annee}-12-31",
                'revenue' => $ca,
            ]);
        }

        $this->annonce(['siren' => '100000001', 'forme_juridique' => '6540', 'code_naf' => '68.20B']);

        $this->reconstruire();

        // Défaut corrigé par D2 (#193) : le dernier CA connu est nul, la SCI est patrimoniale (1).
        $this->assertSame(0, (int) $this->vendeur('100000001')->is_patrimonial);
    }

    public function test_le_dirigeant_melange_aujourd_hui_deux_annonces(): void
    {
        $this->annonce([
            'siren' => '200000002',
            'date_publication' => now()->subMonths(6)->toDateString(),
            'nom_dirigeant' => 'ZOLA',
            'date_naissance_dirigeant' => '1950-01',
            'fonction_dirigeant' => 'Gérant',
        ]);
        $this->annonce([
            'siren' => '200000002',
            'nom_dirigeant' => 'ADAM',
            'date_naissance_dirigeant' => '1980-06',
            'fonction_dirigeant' => 'Président',
        ]);

        $this->reconstruire();

        $vendeur = $this->vendeur('200000002');

        // Défaut corrigé par D3 (#194) : nom de la première annonce, naissance et fonction de la
        // seconde ; seul le nom changera, en 'ADAM'.
        $this->assertSame('ZOLA', $vendeur->nom_dirigeant);
        $this->assertSame('1980-06', $vendeur->date_naissance_dirigeant);
        $this->assertSame('Président', $vendeur->fonction_dirigeant);
    }

    public function test_une_cession_de_l_annee_courante_n_exclut_pas_aujourd_hui(): void
    {
        $this->annonce(['siren' => '300000003']);
        $this->annonce([
            'siren' => '300000003',
            'type_annonce' => 'cession_fonds',
            'date_publication' => now()->toDateString(),
        ]);

        $this->annonce(['siren' => '300000004']);
        $this->annonce([
            'siren' => '300000004',
            'type_annonce' => 'cession_fonds',
            'date_publication' => '2025-06-01',
        ]);

        $this->reconstruire();

        // Défaut corrigé par D6 (#196) : cédée cette année, l'entreprise sort de la liste ; seule
        // la première assertion changera.
        $this->assertNotNull($this->vendeur('300000003'));
        $this->assertNull($this->vendeur('300000004'));
    }

    public function test_une_annonce_publiee_le_jour_seuil_des_24_mois_est_gardee(): void
    {
        // Même seuil que `vendeur:calculate-scores` (R56) : une date, pas une date et heure.
        $this->annonce(['siren' => '500000005', 'date_publication' => now()->subMonths(24)->toDateString()]);

        $this->reconstruire();

        $this->assertNotNull($this->vendeur('500000005'));
    }

    public function test_un_echec_de_l_insertion_supprime_la_table_de_travail_et_garde_la_table_en_service(): void
    {
        $this->annonce(['siren' => '600000006']);
        $this->reconstruire();

        $this->annonce(['siren' => '600000007']);

        // Échec simulé au moment de remplir la table de travail, quelle qu'en soit la cause.
        DB::connection()->beforeExecuting(function (string $sql): void {
            if (str_contains($sql, 'INSERT INTO vendeur_potentiels_new')) {
                throw new RuntimeException('échec simulé de l\'insertion');
            }
        });

        try {
            $this->artisan('vendeur:rebuild-potentiels')->run();
            $this->fail('L\'exception aurait dû être relancée.');
        } catch (RuntimeException $e) {
            $this->assertSame('échec simulé de l\'insertion', $e->getMessage());
        }

        $this->assertFalse(Schema::hasTable('vendeur_potentiels_new'));
        $this->assertNotNull($this->vendeur('600000006'));
        $this->assertNull($this->vendeur('600000007'));
    }

    public function test_un_nom_plus_long_que_la_colonne_est_coupe(): void
    {
        // Sans raison sociale SIRENE, le nom vient du JSON BODACC, sans longueur bornée : en mode
        // strict, 300 caractères dans un `varchar(255)` faisaient échouer toute la reconstruction.
        $nom = str_repeat('A', 300);
        $this->annonce([
            'siren' => '400000004',
            'raison_sociale' => null,
            'bodacc_raw' => json_encode(['fields' => ['commercant' => $nom]]),
        ]);

        $this->reconstruire();

        $this->assertSame(str_repeat('A', 255), $this->vendeur('400000004')->raison_sociale);
    }
}
