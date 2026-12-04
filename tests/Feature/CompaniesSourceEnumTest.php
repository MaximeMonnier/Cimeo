<?php

namespace Tests\Feature;

use App\Domaines\Identite\Ecriture\IdentiteEntreprise;
use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SchemaEnum;
use Tests\TestCase;

/**
 * Garde-fou du piège de l'ENUM : une valeur écrite dans `companies.source` mais absente de l'ENUM
 * était rangée par MySQL en VALEUR D'ERREUR `''` — et toute comparaison à un littéral hors
 * énumération la matchait, rendant `source='xxxxx'` indiscernable de `source='bodacc_sync_cession'`.
 * Aucune exception, aucun écran cassé : seulement un contrôle d'exploitation faux.
 */
class CompaniesSourceEnumTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function test_l_enum_accepte_toutes_les_sources_ecrites_par_l_identite(): void
    {
        $autorisees = SchemaEnum::values('companies', 'source');

        foreach ([IdentiteEntreprise::SOURCE_AJOUT, IdentiteEntreprise::SOURCE_CREATION] as $source) {
            $this->assertContains(
                $source,
                $autorisees,
                "`{$source}` est écrite par IdentiteEntreprise mais absente de l'ENUM companies.source : "
                ."MySQL la rangera en valeur d'erreur `''`."
            );
        }
    }

    /** @test */
    public function test_chaque_valeur_de_l_enum_se_relit_a_l_identique(): void
    {
        foreach (SchemaEnum::values('companies', 'source') as $source) {
            $company = Company::factory()->create(['source' => $source]);

            $this->assertSame($source, $company->fresh()->source);
        }
    }

    /** @test */
    public function test_une_valeur_inconnue_ne_matche_plus_les_lignes_synchronisees(): void
    {
        Company::factory()->create(['source' => 'bodacc_sync']);
        Company::factory()->create(['source' => 'bodacc_sync_cession']);

        // Le symptôme d'origine : un littéral absent de l'ENUM matchait la valeur d'erreur `''`,
        // donc toutes les lignes de synchronisation. Il ne doit plus rien rendre.
        $this->assertSame(0, Company::where('source', 'xxxxx')->count());

        $this->assertSame(1, Company::where('source', 'bodacc_sync')->count());
        $this->assertSame(1, Company::where('source', 'bodacc_sync_cession')->count());
    }
}
