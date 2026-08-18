<?php

namespace Tests\Unit\Services\Scoring;

use App\Models\Company;
use App\Services\NafService;
use App\Services\Scoring\Criteria\HealthCriterion;
use App\Services\Scoring\Criteria\SectorCriterion;
use App\Services\Scoring\Criteria\SizeCriterion;
use App\Services\Scoring\Criteria\Vendeur\AgeDirigeantCriterion;
use App\Services\Scoring\Criteria\Vendeur\AncienneteCriterion;
use App\Services\Scoring\Criteria\Vendeur\IntensiteSignauxCriterion;
use App\Services\Scoring\Criteria\Vendeur\SecteurCessionCriterion;
use App\Services\Scoring\Criteria\Vendeur\TypeSignauxCriterion;
use Tests\Support\DateRelative;
use Tests\Support\SchemaEnum;
use Tests\TestCase;

/**
 * Test de caractérisation des 8 critères de scoring qui n'ont pas besoin de la base.
 *
 * Un barème faux ne lève rien : il produit des scores faux sur 35 049 opportunités et 183 738
 * scores vendeur. Seul un golden le voit. Les 5 critères qui requêtent la base sont figés à part
 * (`Tests\Feature\Scoring\ScorersGoldenTest`) — voir `tests/CLAUDE.md` §4.3.
 *
 * Régénérer après un changement VOULU (et relire le diff avant de commiter) :
 *     SCORING_GOLDEN_UPDATE=1 php artisan test --filter=ScoringGoldenTest
 */
class ScoringGoldenTest extends TestCase
{
    private const SNAPSHOT = __DIR__ . '/snapshots/scoring_golden.json';

    /**
     * ⚠️ Aucune date figée ici, et ce n'est pas un oubli : `AgeDirigeantCriterion` calcule avec
     * `date('Y')` et `AncienneteCriterion` avec `new \DateTime()` — deux appels natifs que
     * `Carbon::setTestNow()` n'intercepte PAS. Les entrées datées sont donc construites
     * RELATIVEMENT à aujourd'hui (`naissancePourAge`, `creationIlYA`), ce qui rend le résultat
     * stable dans le temps là où une date en dur dériverait d'un an chaque 1er janvier.
     */
    public function test_les_scores_des_criteres_purs_sont_inchanges(): void
    {
        $actual = $this->buildSnapshot();

        if (getenv('SCORING_GOLDEN_UPDATE')) {
            $this->writeSnapshot($actual);
            $this->markTestSkipped('Snapshot régénéré (' . count($actual) . ' cas) — relire le diff git.');
        }

        $this->assertFileExists(
            self::SNAPSHOT,
            'Snapshot absent. Générer avec : SCORING_GOLDEN_UPDATE=1 php artisan test --filter=ScoringGoldenTest'
        );

        $expected = json_decode(file_get_contents(self::SNAPSHOT), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(
            array_keys($expected),
            array_keys($actual),
            'Le corpus a changé de composition — golden et corpus doivent évoluer ensemble.'
        );

        $diffs = [];
        foreach ($expected as $cas => $ref) {
            if ($actual[$cas] !== $ref) {
                $diffs[] = sprintf(
                    "  %s\n    attendu %s\n    obtenu  %s",
                    $cas,
                    json_encode($ref, JSON_UNESCAPED_UNICODE),
                    json_encode($actual[$cas], JSON_UNESCAPED_UNICODE)
                );
            }
        }

        $this->assertSame([], $diffs, sprintf(
            "%d cas sur %d ont changé de score :\n%s",
            count($diffs),
            count($expected),
            implode("\n", array_slice($diffs, 0, 10)) . (count($diffs) > 10 ? "\n  … (" . (count($diffs) - 10) . ' autres)' : '')
        ));
    }

    /**
     * Le corpus doit atteindre CHAQUE famille — sinon le golden ne protège pas ce qu'on croit :
     * c'est `SecteurCessionCriterion` qui distingue 10, 6 et 3 points selon la famille.
     *
     * ⚠️ Mesuré sur le corpus COMPLET : `autres_non_classe` est la famille de repli, elle ne
     * déclare aucun préfixe et n'est donc atteinte que par les codes malformés.
     */
    public function test_le_corpus_atteint_toutes_les_familles(): void
    {
        $naf      = new NafService();
        $codes    = array_filter($this->codesNaf(), fn ($code) => $code !== null);
        $atteints = array_map(fn ($code) => $naf->familleSlug($code), $codes);

        $manquantes = array_values(array_diff(array_keys(config('naf.familles', [])), $atteints));

        $this->assertSame([], $manquantes, 'Familles jamais exercées par le corpus : ' . implode(', ', $manquantes));
    }

    /** Chaque `health_status` que la base peut réellement porter doit être exercé. */
    public function test_le_corpus_couvre_tout_l_enum_health_status(): void
    {
        $manquants = array_values(array_diff(
            SchemaEnum::values('companies', 'health_status'),
            $this->healthStatuses()
        ));

        $this->assertSame([], $manquants, 'Statuts de santé jamais exercés : ' . implode(', ', $manquants));
    }

    /** @return array<string, array<string, mixed>> */
    private function buildSnapshot(): array
    {
        $naf      = new NafService();
        $snapshot = [];

        // ── Reprise — evaluate(Company) ────────────────────────────────────────
        $sector = new SectorCriterion($naf);
        foreach ($this->codesNaf() as $code) {
            $snapshot['sector|' . ($code ?? '<null>')] = $sector->evaluate($this->company(['naf_code' => $code]));
        }

        $size = new SizeCriterion();
        foreach ($this->effectifs() as $effectifs) {
            $snapshot['size|' . ($effectifs ?? '<null>')] = $size->evaluate($this->company(['effectifs' => $effectifs]));
        }

        $health = new HealthCriterion();
        foreach ($this->healthStatuses() as $statut) {
            $snapshot['health|' . $statut] = $health->evaluate($this->company(['health_status' => $statut]));
        }

        // ── Vendeur — evaluate(array) ──────────────────────────────────────────
        $age = new AgeDirigeantCriterion();
        foreach ($this->naissances() as $cas => $naissance) {
            $snapshot["age_dirigeant|{$cas}"] = $age->evaluate(['date_naissance_dirigeant' => $naissance]);
        }

        $anciennete = new AncienneteCriterion();
        foreach ($this->creations() as $cas => $creation) {
            $snapshot["anciennete|{$cas}"] = $anciennete->evaluate(['date_creation_entreprise' => $creation]);
        }

        $intensite = new IntensiteSignauxCriterion();
        foreach ($this->nbSignaux() as $cas => $nb) {
            $snapshot["intensite_signaux|{$cas}"] = $intensite->evaluate($nb === null ? [] : ['nb_signaux' => $nb]);
        }

        $types = new TypeSignauxCriterion();
        foreach ($this->typesSignaux() as $cas => $valeur) {
            $snapshot["type_signaux|{$cas}"] = $types->evaluate(['types_signaux' => $valeur]);
        }

        $secteur = new SecteurCessionCriterion($naf);
        foreach ($this->codesNaf() as $code) {
            $snapshot['secteur_cession|' . ($code ?? '<null>')] = $secteur->evaluate(['code_naf' => $code]);
        }

        return $snapshot;
    }

    /**
     * Entreprise synthétique — aucune relation posée : les 3 critères de reprise figés ici ne
     * lisent que des colonnes. Les deux qui requêtent la base sont dans le golden Feature.
     *
     * @param array<string, mixed> $attributs
     */
    private function company(array $attributs): Company
    {
        return (new Company())->forceFill($attributs + [
            'id'            => 1,
            'name'          => 'GOLDEN SAS',
            'siren'         => '000000001',
            'naf_code'      => '62.01Z',
            'health_status' => 'liquidation',
            'effectifs'     => 12,
        ]);
    }

    /**
     * Un code par famille, plus les formes réellement rencontrées en base (§8.5).
     *
     * @return list<?string>
     */
    private function codesNaf(): array
    {
        return array_merge(array_values($this->codesParFamille()), [
            null,        // naf_code non renseigné
            '',          // chaîne vide
            '6201Z',     // ancienne forme non pointée
            '62',        // division seule
            '0000Z',     // marqueur « inconnu »
            ' 62.01Z',   // espace parasite en tête
            'XX.YYZ',    // valeur non numérique
        ]);
    }

    /**
     * Un code NAF complet par famille, DÉRIVÉ de ses préfixes déclarés — jamais écrit en dur,
     * sinon un éclatement de famille laisserait le corpus derrière lui.
     *
     * @return array<string, string> slug => code canonique
     */
    private function codesParFamille(): array
    {
        $naf       = new NafService();
        $millesime = $naf->millesimeDefaut();
        $codes     = [];

        foreach (config('naf.familles', []) as $slug => $famille) {
            foreach ($famille['prefixes'][$millesime] ?? [] as $prefixe) {
                // Le préfixe le plus LONG gagne : compléter avec un chiffre quelconque peut tomber
                // dans une autre famille. On garde le premier complément qui reste dans la sienne.
                foreach (range(0, 9) as $chiffre) {
                    // Un code NAF fait 5 caractères : 4 chiffres + 1 lettre. Un préfixe de 5
                    // (`5610A`, issu du split de la division 56) EST déjà un code — lui ajouter
                    // un `Z` fabriquerait `5610AZ`, qui n'existe pas.
                    $brut = strlen((string) $prefixe) >= 5
                        ? (string) $prefixe
                        : str_pad((string) $prefixe, 4, (string) $chiffre) . 'Z';

                    $code = substr($brut, 0, 2) . '.' . substr($brut, 2);

                    if ($naf->familleSlug($code) === $slug) {
                        $codes[$slug] = $code;
                        continue 3;
                    }
                }
            }
        }

        return $codes;
    }

    /** @return list<?int> */
    private function effectifs(): array
    {
        // ⚠️ `0` veut dire « non renseigné », pas « aucun salarié » (§8.5) — les deux bornes de
        //    chaque palier sont exercées, c'est là que se cachent les erreurs de barème.
        return [null, 0, 1, 5, 6, 9, 10, 20, 21, 50, 51, 100, 101, 250, 251, 10000];
    }

    /** @return list<string> */
    private function healthStatuses(): array
    {
        return ['healthy', 'in_difficulty', 'collective_procedure', 'judicial_recovery', 'liquidation', 'unknown', 'valeur_inconnue'];
    }

    /** @return array<string, ?string> */
    private function naissances(): array
    {
        $cas = ['absent' => null, 'format_invalide' => '1960', 'jour_en_trop' => '1960-05-12'];

        // Bornes de plausibilité (18-110) et les deux côtés de chaque palier du barème.
        foreach ([17, 18, 39, 40, 49, 50, 54, 55, 59, 60, 65, 70, 71, 78, 79, 110, 111] as $age) {
            $cas["age_{$age}"] = DateRelative::naissancePourAge($age);
        }

        return $cas;
    }

    /** @return array<string, ?string> */
    private function creations(): array
    {
        $cas = ['absente' => null, 'invalide' => 'pas-une-date'];

        foreach ([0, 1, 2, 4, 5, 9, 10, 14, 15, 19, 20, 50] as $ans) {
            $cas["ans_{$ans}"] = DateRelative::creationIlYA($ans);
        }

        return $cas;
    }

    /** @return array<string, ?int> */
    private function nbSignaux(): array
    {
        return ['cle_absente' => null, 'zero' => 0, 'un' => 1, 'deux' => 2, 'trois' => 3, 'quatre' => 4, 'cinq' => 5, 'douze' => 12];
    }

    /** @return array<string, string> */
    private function typesSignaux(): array
    {
        return [
            'vide'          => '',
            'virgules'      => ',,',
            'direction'     => 'direction',
            'capital'       => 'capital',
            'siege'         => 'siege',
            'activite'      => 'activite',
            'autre'         => 'autre',
            'inconnu'       => 'inconnu',
            'doublon'       => 'direction,direction',
            'deux'          => 'direction,capital',
            'les_quatre'    => 'direction,capital,siege,activite',   // 27 points → plafonné à 20
            'avec_inconnus' => 'direction,inconnu,autre',
        ];
    }



    /** @param array<string, mixed> $snapshot */
    private function writeSnapshot(array $snapshot): void
    {
        if (! is_dir(dirname(self::SNAPSHOT))) {
            mkdir(dirname(self::SNAPSHOT), 0755, true);
        }

        file_put_contents(
            self::SNAPSHOT,
            json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n"
        );
    }
}
