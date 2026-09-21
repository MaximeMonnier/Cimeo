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

    /**
     * ⚠️ Hôtellerie et Restauration sont DEUX familles depuis août 2026 : l'hôtellerie est
     * capitalistique et adossée à des murs, la restauration se cède en fonds de commerce.
     * Deux types d'acquéreurs, deux méthodes de valorisation.
     *
     * @test
     */
    public function test_hotellerie_et_restauration_sont_separees(): void
    {
        $this->assertSame('Restauration traditionnelle', $this->service->familleLabelForCode('56.10A'));
        $this->assertSame('Hôtellerie',                  $this->service->familleLabelForCode('55.10Z'));
    }

    /**
     * La division 56 pesait 26 % des cessions — au-delà du seuil où une famille cesse de
     * discriminer. Elle porte trois métiers M&A distincts (acquéreurs, multiples et due diligence
     * différents), isolés par des préfixes à 4 et 5 caractères.
     *
     * ⚠️ Le résiduel garde le slug `restauration` : un slug ne se renomme jamais, seul son
     *    libellé change. Il ne couvre plus que traiteurs, collective et cafétérias.
     *
     * @test
     */
    public function test_la_division_56_est_eclatee_en_trois_metiers(): void
    {
        $this->assertSame('restauration_traditionnelle', $this->service->familleSlug('56.10A'));
        $this->assertSame('restauration_rapide',         $this->service->familleSlug('56.10C'));
        $this->assertSame('debits_boissons',             $this->service->familleSlug('56.30Z'));

        // Ce que le split ne prend PAS reste au résiduel de la division.
        $this->assertSame('restauration', $this->service->familleSlug('56.21Z'), 'Traiteurs');
        $this->assertSame('restauration', $this->service->familleSlug('56.29A'), 'Collective');
        $this->assertSame('restauration', $this->service->familleSlug('56.10B'), 'Cafétérias');
    }

    /**
     * Un filtre sur un slug DISPARU doit survivre à un éclatement d'éclatement.
     *
     * ⚠️ Une LIGNE stockée est ambiguë après un split et se recalcule depuis le code NAF
     *    (`naf:recompute-familles`) ; un FILTRE sur un slug que plus aucune ligne ne porte, lui,
     *    se traduit — il rendrait 0 sans rien signaler.
     *
     * @test
     */
    public function test_un_filtre_s_etend_jusqu_aux_familles_du_second_split(): void
    {
        // Slug DISPARU, éclaté AVANT la division 56 : la chaîne doit être remontée jusqu'aux
        // feuilles, sinon un signet « Restauration & CHR » perd les trois familles les plus
        // nombreuses sans la moindre erreur.
        $chr = ['restauration', 'hotellerie', 'restauration_traditionnelle', 'restauration_rapide', 'debits_boissons'];
        $this->assertEqualsCanonicalizing($chr, $this->service->expandFamille('restauration_chr'));

        // Un signet ancien porte le LIBELLÉ, pas le slug — les deux doivent rendre la même chose.
        $this->assertEqualsCanonicalizing($chr, $this->service->resolveFamilles(['Restauration & CHR']));
    }

    /**
     * ADR-008 — un slug qui EXISTE ENCORE vaut exactement ce qu'il dit, même si son sens a rétréci.
     *
     * ⚠️ Le test qui manquait. Étendre `restauration` faisait rendre la division 56 entière à qui
     *    cochait « Restauration collective & traiteur » dans la liste déroulante (8 585 vendeurs
     *    pour 548), colonne Secteur affichant « Restauration rapide ». Un signet posé avant
     *    l'éclatement est traduit une fois pour toutes par `saved-searches:expand-familles`, pas
     *    réinterprété à chaque lecture.
     *
     * @test
     */
    public function test_un_slug_survivant_ne_s_etend_pas(): void
    {
        $this->assertSame(['restauration'], $this->service->expandFamille('restauration'));
        $this->assertSame(['commerce_distribution'], $this->service->expandFamille('commerce_distribution'));

        $this->assertSame(['restauration'], $this->service->resolveFamilles(['Restauration collective & traiteur']));
    }

    /**
     * `descendantsDe()` garde la filiation COMPLÈTE — c'est ce que réécrit la commande de migration.
     *
     * @test
     */
    public function test_la_filiation_complete_reste_lisible_pour_la_migration(): void
    {
        $division56 = ['restauration', 'restauration_traditionnelle', 'restauration_rapide', 'debits_boissons'];

        $this->assertEqualsCanonicalizing($division56, $this->service->descendantsDe('restauration'));
        $this->assertEqualsCanonicalizing(
            ['commerce_distribution', 'automobile'],
            $this->service->descendantsDe('commerce_distribution'),
        );
    }

    /** Une famille jamais éclatée s'étend à elle-même, et à rien d'autre. */
    public function test_une_famille_intacte_ne_s_etend_pas(): void
    {
        $this->assertSame(['immobilier'], $this->service->expandFamille('immobilier'));
        $this->assertSame(['immobilier'], $this->service->descendantsDe('immobilier'));
    }

    /** @test */
    public function test_famille_commerce_alimentaire(): void
    {
        $this->assertSame('Commerce alimentaire', $this->service->familleLabelForCode('47.11Z'));
        $this->assertSame('Commerce alimentaire', $this->service->familleLabelForCode('47.21Z'));
    }

    /** @test */
    public function test_famille_commerce_non_alimentaire(): void
    {
        // 47.51Z (textiles) → '47' → Commerce non alimentaire
        // mais n'est pas préfixé par 471 ni 472 → doit tomber sur Commerce non alimentaire
        $this->assertSame('Commerce non alimentaire', $this->service->familleLabelForCode('47.51Z'));
    }

    /** @test */
    public function test_famille_btp(): void
    {
        $this->assertSame('BTP & Construction', $this->service->familleLabelForCode('41.10A'));
        $this->assertSame('BTP & Construction', $this->service->familleLabelForCode('43.21A'));
    }

    /** @test */
    public function test_famille_sante(): void
    {
        $this->assertSame('Santé & Pharmacie', $this->service->familleLabelForCode('86.10Z'));
    }

    /** @test */
    public function test_famille_catch_all_pour_code_non_classe(): void
    {
        // Division 84 (administration publique) : volontairement dans aucune famille M&A.
        // ⚠️ Ne pas reprendre 62 (Tech & Numérique depuis juin 2026) ni aucune division déjà
        // couverte — les seules encore au catch-all sont 05-09, 84, 94, 97, 98, 99.
        $result = $this->service->familleSlug('84.11Z');
        $this->assertNotEmpty($result);

        // Il doit exister exactement UNE famille sans préfixe : le repli.
        // ⚠️ `['2008' => []]` n'est pas vide — le repli est la famille sans préfixe dans AUCUN
        //    millésime. Même règle que `NafService::catchAll()`.
        $catchAllKeys = collect(config('naf.familles', []))
            ->filter(fn ($definition) => empty(array_filter($definition['prefixes'] ?? [])))
            ->keys();

        $this->assertCount(1, $catchAllKeys, 'Il doit exister exactement un catch-all dans config/naf.php');
        $this->assertSame($catchAllKeys->first(), $result);
    }

    /** @test */
    public function test_famille_sans_point_equivalent_avec_point(): void
    {
        $this->assertSame(
            $this->service->familleLabelForCode('47.11Z'),
            $this->service->familleLabelForCode('4711Z')
        );
    }

    // =========================================================================
    // Invariants du classement (phase 2 — préfixe le plus long gagne)
    // =========================================================================

    /**
     * Le fichier partagé PHP/TS est lu par `config/naf.php` ET par `nafData.ts`.
     *
     * ⚠️ Ce test est le garde-fou du `json_decode` : un fichier illisible donnerait `familles => []`,
     * donc TOUTE la base classée « Autres / Non classé », sans la moindre erreur.
     *
     * @test
     */
    public function test_le_fichier_partage_est_lisible_et_complet(): void
    {
        $familles = config('naf.familles', []);

        $this->assertCount(25, $familles, 'Le fichier partagé doit déclarer 25 familles.');

        foreach ($familles as $slug => $definition) {
            $this->assertMatchesRegularExpression('/^[a-z0-9_]+$/', $slug, "Slug invalide : {$slug}");
            $this->assertNotEmpty($definition['label'], "Libellé manquant pour {$slug}");
            $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/i', $definition['color'], "Couleur invalide pour {$slug}");
            $this->assertArrayHasKey('naf_filter', $definition, "naf_filter manquant pour {$slug}");
            $this->assertIsArray($definition['prefixes'], "prefixes doit être un tableau pour {$slug}");
            $this->assertArrayHasKey(
                NafService::MILLESIME_DEFAUT,
                $definition['prefixes'],
                "Préfixes du millésime par défaut manquants pour {$slug}"
            );
        }

        // L'ordre du fichier est celui des listes déroulantes — le catch-all reste en dernier.
        $this->assertSame('autres_non_classe', array_key_last($familles));
    }

    // =========================================================================
    // Millésime de nomenclature (phase 6 — préparation NAF 2025)
    // =========================================================================

    /** @test */
    public function test_le_millesime_par_defaut_est_2008(): void
    {
        $this->assertSame('2008', $this->service->millesimeDefaut());
        $this->assertSame(['2008'], $this->service->millesimes());
    }

    /** Passer explicitement le millésime par défaut ne doit rien changer. */
    public function test_le_millesime_explicite_equivaut_au_defaut(): void
    {
        foreach (['47.11Z', '47.73Z', '56.10A', '84.11Z'] as $code) {
            $this->assertSame(
                $this->service->familleSlug($code),
                $this->service->familleSlug($code, '2008'),
                "Le millésime explicite diverge du défaut sur {$code}."
            );
        }
    }

    /**
     * Un millésime inconnu n'a AUCUN préfixe : tout tombe au catch-all.
     *
     * ⚠️ Comportement volontaire et figé ici : mieux vaut « tout non classé » — visible
     * immédiatement — qu'un repli silencieux sur 2008 qui ferait passer une faute de frappe
     * pour un classement correct.
     *
     * @test
     */
    public function test_un_millesime_inconnu_ne_classe_rien(): void
    {
        $this->assertSame(
            $this->service->catchAll(),
            $this->service->familleSlug('47.11Z', '1789'),
        );
    }

    /** Le SQL doit suivre le même millésime que le classement PHP. */
    public function test_le_sql_est_millesime(): void
    {
        $sql2008 = $this->service->buildFamilleSQL('code_naf', 'slug', '2008');
        $inconnu = $this->service->buildFamilleSQL('code_naf', 'slug', '1789');

        $this->assertStringContainsString("'commerce_alimentaire'", $sql2008);
        // Aucun préfixe déclaré → le CASE se réduit au catch-all.
        $this->assertStringNotContainsString("'commerce_alimentaire'", $inconnu);
    }

    /**
     * L'invariant qui remplace « ne jamais réordonner config/naf.php ».
     *
     * @test
     */
    public function test_aucun_prefixe_n_est_revendique_par_deux_familles(): void
    {
        $vus         = [];
        $collisions  = [];

        foreach (config('naf.familles', []) as $slug => $definition) {
            foreach (array_merge(...array_values($definition['prefixes'] ?: [[]])) as $prefix) {
                if (isset($vus[$prefix])) {
                    $collisions[] = "'{$prefix}' revendiqué par '{$vus[$prefix]}' ET '{$slug}'";
                }
                $vus[$prefix] = $slug;
            }
        }

        $this->assertSame([], $collisions, implode("\n", $collisions));
    }

    /**
     * La preuve que l'ordre du tableau n'a plus d'effet : on l'inverse, le classement ne bouge pas.
     *
     * ⚠️ Avant la phase 2, remonter 'Commerce non alimentaire' (préfixe '47') en tête suffisait à
     * reclasser silencieusement pharmacies et commerces alimentaires.
     *
     * @test
     */
    public function test_l_ordre_des_familles_dans_le_config_n_a_plus_d_effet(): void
    {
        $codes = ['47.11Z', '47.73Z', '47.51Z', '56.10A', '86.10Z', '62.01Z', '41.10A'];

        $reference = [];
        foreach ($codes as $code) {
            $reference[$code] = $this->service->familleLabelForCode($code);
        }

        // Le pire cas : le préfixe le plus général ('47') placé en tout premier.
        $familles = config('naf.familles', []);
        $inverse  = ['commerce_non_alimentaire' => $familles['commerce_non_alimentaire']]
            + array_reverse($familles, preserve_keys: true);

        config(['naf.familles' => $inverse]);
        $autre = new NafService();   // instance neuve : l'index est mémoïsé par instance

        foreach ($codes as $code) {
            $this->assertSame(
                $reference[$code],
                $autre->familleLabelForCode($code),
                "Le classement de {$code} dépend encore de l'ordre du config."
            );
        }
    }

    /**
     * Les deux codes qui PROUVENT que le mécanisme du préfixe le plus long fonctionne
     * réellement — sur la famille ET sur le score.
     *
     * `5829` (édition de logiciels) sort de la division 58 (médias) pour aller au logiciel, et
     * `4773` (pharmacies) sort de la division 47 (commerce de détail) pour aller à la santé.
     * Si l'un des deux retombait sur sa division, tout le découpage à 4 chiffres serait mort
     * sans que rien ne le signale.
     *
     * @test
     */
    public function test_les_sous_classes_l_emportent_sur_leur_division(): void
    {
        // Famille : la sous-classe gagne
        $this->assertSame('logiciel_it',     $this->service->familleSlug('58.29A'));
        $this->assertSame('logiciel_it',     $this->service->familleSlug('58.21Z'));
        $this->assertSame('sante_pharmacie', $this->service->familleSlug('47.73Z'));

        // …et le reste de la division ne bouge pas
        $this->assertSame('medias_communication',     $this->service->familleSlug('58.11Z'));
        $this->assertSame('commerce_non_alimentaire', $this->service->familleSlug('47.51Z'));

        // Score : même règle, sinon une pharmacie hériterait du 18 du commerce de détail
        $this->assertSame(30, $this->service->scoreValue('58.29A'), 'Édition de logiciels');
        $this->assertSame(16, $this->service->scoreValue('58.11Z'), 'Édition de livres');
        $this->assertSame(25, $this->service->scoreValue('47.73Z'), 'Pharmacie');
        $this->assertSame(18, $this->service->scoreValue('47.51Z'), 'Commerce de détail');
    }

    /** Le score doit accepter les deux formats de saisie, comme le classement. */
    public function test_le_score_est_insensible_au_format_du_code(): void
    {
        $this->assertSame($this->service->scoreValue('58.29A'), $this->service->scoreValue('5829A'));
        $this->assertSame($this->service->scoreValue('47.73Z'), $this->service->scoreValue('4773Z'));
    }

    /** @test */
    public function test_le_prefixe_le_plus_long_gagne(): void
    {
        // 4773 (4 car.) doit l'emporter sur 47 (2 car.)
        $this->assertSame('Santé & Pharmacie', $this->service->familleLabelForCode('47.73Z'));
        // 471 (3 car.) doit l'emporter sur 47
        $this->assertSame('Commerce alimentaire', $this->service->familleLabelForCode('47.11Z'));
        // aucun préfixe long ne matche → 47 s'applique
        $this->assertSame('Commerce non alimentaire', $this->service->familleLabelForCode('47.51Z'));
    }

    /** Le SQL doit tester les préfixes longs AVANT les courts, sinon il diverge de famille(). */
    public function test_build_famille_sql_ordonne_les_when_par_longueur_decroissante(): void
    {
        $sql = $this->service->buildFamilleSQL('code_naf');

        // 6 et 5 depuis l'éclatement de la division 56 : ses préfixes font 5 caractères ('5610A'),
        // donc 6 sous forme pointée ('56.10A'). Les longueurs sont dérivées des préfixes déclarés.
        $longueurs = [6, 5, 4, 3, 2];
        $positions = [];

        foreach ($longueurs as $len) {
            $pos = strpos($sql, ", {$len})");
            $this->assertNotFalse($pos, "Aucun WHEN de longueur {$len} dans le SQL généré.");
            $positions[$len] = $pos;
        }

        foreach (array_slice($longueurs, 1) as $i => $len) {
            $precedent = $longueurs[$i];
            $this->assertLessThan(
                $positions[$len],
                $positions[$precedent],
                "Les préfixes à {$precedent} doivent précéder ceux à {$len}."
            );
        }
    }

    // =========================================================================
    // familleColor
    // =========================================================================

    /** @test */
    public function test_famille_color_retourne_couleur_definie(): void
    {
        $color = $this->service->familleColor('restauration_chr');
        $this->assertMatchesRegularExpression('/^#[0-9a-fA-F]{6}$/', $color);
    }

    /** @test */
    public function test_famille_color_fallback_pour_famille_inconnue(): void
    {
        $color = $this->service->familleColor('slug_inconnu');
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

    /**
     * Le `REPLACE()` est ce qui rendait la colonne non indexable — il ne doit jamais revenir.
     *
     * @test
     */
    public function test_build_famille_sql_n_utilise_jamais_replace(): void
    {
        $sql = $this->service->buildFamilleSQL('naf_code');

        $this->assertStringNotContainsString('REPLACE', $sql);
        $this->assertStringContainsString('LEFT(naf_code,', $sql);
    }

    /**
     * Chaque préfixe est émis dans ses deux formes, ce qui rend l'expression valable sur une
     * colonne pointée comme non pointée — sans quoi il faudrait deux modes et le quirk pourrait
     * réapparaître.
     *
     * @test
     */
    public function test_build_famille_sql_emet_les_deux_formes_de_prefixe(): void
    {
        $sql = $this->service->buildFamilleSQL('code_naf');

        $this->assertStringContainsString("'4773'", $sql, 'Forme non pointée absente.');
        $this->assertStringContainsString("'47.73'", $sql, 'Forme pointée absente.');
        $this->assertStringContainsString("'471'", $sql);
        $this->assertStringContainsString("'47.1'", $sql);
    }

    /** @test */
    public function test_build_famille_sql_gere_null_et_vide(): void
    {
        $sql = $this->service->buildFamilleSQL('code_naf');

        $this->assertStringContainsString("WHEN code_naf IS NULL OR code_naf = ''", $sql);
    }
}
