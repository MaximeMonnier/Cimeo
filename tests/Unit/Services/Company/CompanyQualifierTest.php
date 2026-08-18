<?php

namespace Tests\Unit\Services\Company;

use App\DTO\Bodacc\BodaccAnnouncementDto;
use App\DTO\Bodacc\BodaccDto;
use App\Services\Company\CompanyQualifier;
use Tests\TestCase;

/**
 * Caractérisation de `CompanyQualifier` — c'est lui qui pose `is_target`, donc tout le pipeline
 * en aval (scoring, valorisation, carte) ne voit que ce qu'il a qualifié.
 *
 * Aucune base : `qualifyFromBodacc()` et `qualifyAnnouncement()` ne lisent que leurs arguments.
 * Les deux dettes connues (`CLAUDE.md` §9) sont FIGÉES telles quelles, pas corrigées — leur test
 * les nomme.
 */
class CompanyQualifierTest extends TestCase
{
    private CompanyQualifier $qualifier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->qualifier = new CompanyQualifier();
    }

    public function test_sans_annonce_l_entreprise_est_saine_et_hors_cible(): void
    {
        $resultat = $this->qualifier->qualifyFromBodacc(new BodaccDto('123456789', []));

        $this->assertSame('healthy', $resultat['health_status']);
        $this->assertFalse($resultat['is_target']);
        $this->assertNull($resultat['procedure_date']);
    }

    public function test_une_annonce_sans_mot_cle_laisse_le_statut_inconnu(): void
    {
        $resultat = $this->qualifier->qualifyFromBodacc($this->dto([
            $this->annonce(typeLib: 'Vente de fonds de commerce', date: '2026-08-01'),
        ]));

        $this->assertSame('unknown', $resultat['health_status']);
        $this->assertFalse($resultat['is_target'], 'Sans procédure détectée, aucune entreprise ne doit entrer dans le périmètre.');
    }

    /**
     * `procedure_type` prend `typeLib` quand il existe, `type` sinon — c'est ce champ qui
     * s'affiche sur la fiche.
     */
    public function test_une_procedure_detectee_remplit_les_quatre_champs(): void
    {
        $resultat = $this->qualifier->qualifyFromBodacc($this->dto([
            $this->annonce(type: 'JUG', typeLib: 'Jugement de liquidation judiciaire', date: '2026-07-15'),
        ]));

        $this->assertSame([
            'health_status'  => 'liquidation',
            'procedure_date' => '2026-07-15',
            'procedure_type' => 'Jugement de liquidation judiciaire',
            'is_target'      => true,
        ], $resultat);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('motsClesParStatut')]
    public function test_chaque_famille_de_mots_cles_donne_son_statut(string $texte, string $attendu): void
    {
        $resultat = $this->qualifier->qualifyFromBodacc($this->dto([
            $this->annonce(typeLib: $texte, date: '2026-08-01'),
        ]));

        $this->assertSame($attendu, $resultat['health_status'], "« {$texte} » devrait qualifier en {$attendu}.");
        $this->assertTrue($resultat['is_target']);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function motsClesParStatut(): array
    {
        return [
            'liquidation judiciaire'   => ['Jugement de liquidation judiciaire', 'liquidation'],
            'liquidation seule'        => ['Ouverture de liquidation', 'liquidation'],
            'insuffisance d actif'     => ['Clôture pour insuffisance d\'actif', 'liquidation'],
            'redressement judiciaire'  => ['Jugement de redressement judiciaire', 'judicial_recovery'],
            'redressement seul'        => ['Plan de redressement', 'judicial_recovery'],
            'continuation'             => ['Plan de continuation', 'judicial_recovery'],
            // ⚠️ La sauvegarde est qualifiée `collective_procedure` : `safeguard` n'existe PAS
            //    dans l'enum `companies.health_status`, seulement dans celui des annonces.
            'sauvegarde'               => ['Procédure de sauvegarde', 'collective_procedure'],
        ];
    }

    /** L'annonce la plus récente décide, quel que soit l'ordre dans lequel le BODACC les rend. */
    public function test_l_annonce_la_plus_recente_determine_le_statut(): void
    {
        $resultat = $this->qualifier->qualifyFromBodacc($this->dto([
            $this->annonce(typeLib: 'Jugement de liquidation judiciaire', date: '2023-01-10'),
            $this->annonce(typeLib: 'Jugement de redressement judiciaire', date: '2026-06-01'),
            $this->annonce(typeLib: 'Procédure de sauvegarde', date: '2024-03-05'),
        ]));

        $this->assertSame('judicial_recovery', $resultat['health_status']);
        $this->assertSame('2026-06-01', $resultat['procedure_date']);
    }

    /**
     * ⚠️ DETTE FIGÉE (`CLAUDE.md` §9) — une annonce non datée reçoit le timestamp 0 et se range
     * donc EN DERNIER. Elle ne peut jamais déterminer le statut tant qu'une annonce datée porte
     * une procédure, même bien plus ancienne. Comportement actuel, pas une intention documentée.
     */
    public function test_une_annonce_non_datee_ne_peut_jamais_l_emporter(): void
    {
        $resultat = $this->qualifier->qualifyFromBodacc($this->dto([
            $this->annonce(typeLib: 'Jugement de liquidation judiciaire', date: 'N/A'),
            $this->annonce(typeLib: 'Jugement de redressement judiciaire', date: '2019-01-01'),
        ]));

        $this->assertSame('judicial_recovery', $resultat['health_status'], 'La liquidation non datée est reléguée en fin de tri.');
        $this->assertSame('2019-01-01', $resultat['procedure_date']);
    }

    /** Une date impossible à parser est traitée comme absente, sans lever. */
    public function test_une_date_illisible_ne_fait_pas_echouer_la_qualification(): void
    {
        $resultat = $this->qualifier->qualifyFromBodacc($this->dto([
            $this->annonce(typeLib: 'Jugement de liquidation judiciaire', date: 'pas-une-date'),
        ]));

        $this->assertSame('liquidation', $resultat['health_status']);
        $this->assertSame('pas-une-date', $resultat['procedure_date'], 'La date brute est recopiée telle quelle, sans validation.');
    }

    /**
     * ⚠️ DETTE FIGÉE — la priorité liquidation > redressement > sauvegarde ne joue qu'à
     * L'INTÉRIEUR d'une annonce (ordre des `elseif`), jamais entre deux annonces de dates
     * différentes. La constante `CompanyQualifier::PRIORITY`, qui décrit l'autre règle, n'est
     * appelée NULLE PART — vérifié par `grep`.
     */
    public function test_la_priorite_ne_joue_qu_a_l_interieur_d_une_annonce(): void
    {
        $melange = $this->qualifier->qualifyFromBodacc($this->dto([
            $this->annonce(typeLib: 'Redressement judiciaire converti en liquidation judiciaire', date: '2026-08-01'),
        ]));

        $this->assertSame('liquidation', $melange['health_status'], 'Dans un même texte, la liquidation gagne.');

        $recentMoinsGrave = $this->qualifier->qualifyFromBodacc($this->dto([
            $this->annonce(typeLib: 'Jugement de liquidation judiciaire', date: '2026-01-01'),
            $this->annonce(typeLib: 'Procédure de sauvegarde', date: '2026-08-01'),
        ]));

        $this->assertSame('collective_procedure', $recentMoinsGrave['health_status'], 'Entre deux annonces, seule la DATE compte — la gravité est ignorée.');
    }

    /**
     * Un mot-clé caché dans le JSON de `content` est bien détecté — mais parce que `content` est
     * concaténé BRUT dans le texte cherché, pas grâce à `analyzeJsonContent()`.
     *
     * ⚠️ Ce test ne couvre donc PAS cette méthode, et aucun ne le peut : elle ne fait que
     * ré-extraire des morceaux d'une chaîne déjà présente. Mesuré — la neutraliser
     * (`return ''`) laisse les 108 tests de la suite verts (`CLAUDE.md` §9).
     */
    public function test_un_mot_cle_dans_le_json_est_detecte(): void
    {
        $resultat = $this->qualifier->qualifyFromBodacc($this->dto([
            $this->annonce(
                typeLib: 'Avis',
                date: '2026-08-01',
                content: json_encode(['jugement' => 'Jugement prononçant la liquidation judiciaire']),
            ),
        ]));

        $this->assertSame('liquidation', $resultat['health_status']);
    }

    /** Un JSON invalide ne doit pas empêcher la détection sur le texte brut. */
    public function test_un_contenu_json_invalide_est_ignore_sans_lever(): void
    {
        $resultat = $this->qualifier->qualifyFromBodacc($this->dto([
            $this->annonce(typeLib: 'Avis', date: '2026-08-01', content: '{ ceci n\'est pas du json — liquidation judiciaire'),
        ]));

        $this->assertSame('liquidation', $resultat['health_status']);
    }

    /**
     * ⚠️ `qualifyAnnouncement()` classe une ANNONCE et rend `safeguard`, valeur légale de
     * `bodacc_announcements.category`. Deux vocabulaires distincts : c'est la confusion entre les
     * deux qui avait laissé une branche morte `safeguard` dans `HealthCriterion`.
     */
    public function test_la_categorie_d_une_annonce_a_son_propre_vocabulaire(): void
    {
        $this->assertSame(
            ['is_collective_procedure' => true, 'category' => 'safeguard'],
            $this->qualifier->qualifyAnnouncement('JUG', null, 'Procédure de sauvegarde')
        );

        $this->assertSame(
            ['is_collective_procedure' => false, 'category' => 'other'],
            $this->qualifier->qualifyAnnouncement('VEN', null, 'Vente de fonds de commerce')
        );
    }

    /** @param BodaccAnnouncementDto[] $annonces */
    private function dto(array $annonces): BodaccDto
    {
        return new BodaccDto('123456789', $annonces);
    }

    private function annonce(
        string $type = 'JUG',
        string $date = '2026-08-01',
        ?string $content = null,
        ?string $typeLib = null,
        ?string $famille = null,
        ?string $familleLib = null,
    ): BodaccAnnouncementDto {
        return new BodaccAnnouncementDto(
            type: $type,
            date: $date,
            content: $content,
            journal: 'BODACC A',
            typeLib: $typeLib,
            famille: $famille,
            familleLib: $familleLib,
        );
    }
}
