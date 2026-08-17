<?php

namespace Tests\Unit\Services;

use App\Services\NafService;
use Tests\TestCase;

/**
 * Tests unitaires pour NafService.
 *
 * Couvre : normalize, divisionCode, shortLabel, famille, familleColor,
 *          scoreValue et buildFamilleSQL.
 */
class NafServiceTest extends TestCase
{
    private NafService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new NafService();
    }

    // =========================================================================
    // normalize
    // =========================================================================

    /** @test */
    public function test_normalize_supprime_le_point(): void
    {
        $this->assertSame('4711Z', $this->service->normalize('47.11Z'));
    }

    /** @test */
    public function test_normalize_sans_point_inchange(): void
    {
        $this->assertSame('4711Z', $this->service->normalize('4711Z'));
    }

    /** @test */
    public function test_normalize_supprime_plusieurs_points(): void
    {
        // Cas pathologique : deux points dans la chaîne
        $this->assertSame('6201Z', $this->service->normalize('62.0.1Z'));
    }

    /** @test */
    public function test_normalize_trimme_les_espaces(): void
    {
        $this->assertSame('4711Z', $this->service->normalize(' 47.11Z '));
    }

    // =========================================================================
    // divisionCode
    // =========================================================================

    /** @test */
    public function test_division_code_extrait_les_deux_premiers_chiffres(): void
    {
        $this->assertSame('47', $this->service->divisionCode('47.11Z'));
        $this->assertSame('62', $this->service->divisionCode('62.01Z'));
        $this->assertSame('86', $this->service->divisionCode('86.10Z'));
    }

    // =========================================================================
    // shortLabel
    // =========================================================================

    /** @test */
    public function test_short_label_ne_depasse_pas_25_caracteres(): void
    {
        // Commerce de détail = 17 chars → pas tronqué
        $label = $this->service->shortLabel('47.11Z');
        $this->assertLessThanOrEqual(25, mb_strlen($label));
        $this->assertNotEmpty($label);
    }

    /** @test */
    public function test_short_label_tronque_les_labels_longs_avec_ellipse(): void
    {
        // "Fabrication de produits informatiques, électroniques et optiques" (div 26) > 25 chars
        $label = $this->service->shortLabel('26.20Z');
        $this->assertLessThanOrEqual(25, mb_strlen($label));
        $this->assertStringEndsWith('…', $label);
    }

    /** @test */
    public function test_short_label_fallback_pour_code_inconnu(): void
    {
        // Division 04 : inexistante dans la NAF rév.2 (elle saute de 03 à 05), donc absente du
        // config → seul cas qui emprunte vraiment le fallback « NAF {div} ».
        $label = $this->service->shortLabel('04.99Z');
        $this->assertStringContainsString('04', $label);
    }

    // =========================================================================
    // famille
    // =========================================================================

    /** @test */
    public function test_famille_restauration(): void
    {
        $this->assertSame('Restauration & CHR', $this->service->famille('56.10A'));
        $this->assertSame('Restauration & CHR', $this->service->famille('55.10Z'));
    }

    /** @test */
    public function test_famille_commerce_alimentaire(): void
    {
        $this->assertSame('Commerce alimentaire', $this->service->famille('47.11Z'));
        $this->assertSame('Commerce alimentaire', $this->service->famille('47.21Z'));
    }

    /** @test */
    public function test_famille_commerce_non_alimentaire(): void
    {
        // 47.51Z (textiles) → '47' → Commerce non alimentaire
        // mais n'est pas préfixé par 471 ni 472 → doit tomber sur Commerce non alimentaire
        $this->assertSame('Commerce non alimentaire', $this->service->famille('47.51Z'));
    }

    /** @test */
    public function test_famille_btp(): void
    {
        $this->assertSame('BTP & Construction', $this->service->famille('41.10A'));
        $this->assertSame('BTP & Construction', $this->service->famille('43.21A'));
    }

    /** @test */
    public function test_famille_sante(): void
    {
        $this->assertSame('Santé & Pharmacie', $this->service->famille('86.10Z'));
    }

    /** @test */
    public function test_famille_catch_all_pour_code_non_classe(): void
    {
        // Division 84 (administration publique) : volontairement dans aucune famille M&A.
        // ⚠️ Ne pas reprendre 62 (Tech & Numérique depuis juin 2026) ni aucune division déjà
        // couverte — les seules encore au catch-all sont 05-09, 84, 94, 97, 98, 99.
        $result = $this->service->famille('84.11Z');
        $this->assertNotEmpty($result);

        // Vérifier qu'il y a exactement un catch-all dans la config (liste vide)
        $familles = config('naf.familles', []);
        $catchAllKeys = collect($familles)->filter(fn ($p) => empty($p))->keys();
        $this->assertCount(1, $catchAllKeys, 'Il doit exister exactement un catch-all dans config/naf.php');
        $this->assertSame($catchAllKeys->first(), $result);
    }

    /** @test */
    public function test_famille_sans_point_equivalent_avec_point(): void
    {
        $this->assertSame(
            $this->service->famille('47.11Z'),
            $this->service->famille('4711Z')
        );
    }

    // =========================================================================
    // familleColor
    // =========================================================================

    /** @test */
    public function test_famille_color_retourne_couleur_definie(): void
    {
        $color = $this->service->familleColor('Restauration & CHR');
        $this->assertMatchesRegularExpression('/^#[0-9a-fA-F]{6}$/', $color);
    }

    /** @test */
    public function test_famille_color_fallback_pour_famille_inconnue(): void
    {
        $color = $this->service->familleColor('Famille Inconnue');
        $this->assertSame('#94a3b8', $color);
    }

    // =========================================================================
    // scoreValue
    // =========================================================================

    /** @test */
    public function test_score_value_tech_retourne_30(): void
    {
        $this->assertSame(30, $this->service->scoreValue('62.01Z'));
        $this->assertSame(30, $this->service->scoreValue('63.11Z'));
    }

    /** @test */
    public function test_score_value_division_inconnue_retourne_15(): void
    {
        $this->assertSame(15, $this->service->scoreValue('99.00Z'));
    }

    // =========================================================================
    // buildFamilleSQL — cohérence avec config/naf.php
    // =========================================================================

    /** @test */
    public function test_build_famille_sql_contient_toutes_les_familles_config(): void
    {
        $sql      = $this->service->buildFamilleSQL('code_naf');
        $familles = config('naf.familles', []);

        foreach ($familles as $famille => $prefixes) {
            if (!empty($prefixes)) {
                $this->assertStringContainsString("'{$famille}'", $sql,
                    "La famille '{$famille}' est absente du SQL généré.");
            }
        }
    }

    /** @test */
    public function test_build_famille_sql_contient_case_when(): void
    {
        $sql = $this->service->buildFamilleSQL('code_naf');

        $this->assertStringContainsString('CASE', $sql);
        $this->assertStringContainsString('WHEN', $sql);
        $this->assertStringContainsString('ELSE', $sql);
        $this->assertStringContainsString('END', $sql);
    }

    /** @test */
    public function test_build_famille_sql_with_dot_utilise_replace(): void
    {
        $sql = $this->service->buildFamilleSQL('naf_code', withDot: true);

        // Pour des préfixes de longueur > 2, un REPLACE doit être généré
        $this->assertStringContainsString("REPLACE(naf_code, '.', '')", $sql);
    }

    /** @test */
    public function test_build_famille_sql_sans_dot_utilise_left_direct(): void
    {
        $sql = $this->service->buildFamilleSQL('code_naf', withDot: false);

        // Sans point : LEFT direct, pas de REPLACE
        $this->assertStringNotContainsString('REPLACE', $sql);
        $this->assertStringContainsString('LEFT(code_naf,', $sql);
    }

    /** @test */
    public function test_build_famille_sql_gere_null_et_vide(): void
    {
        $sql = $this->service->buildFamilleSQL('code_naf');

        $this->assertStringContainsString("WHEN code_naf IS NULL OR code_naf = ''", $sql);
    }
}
