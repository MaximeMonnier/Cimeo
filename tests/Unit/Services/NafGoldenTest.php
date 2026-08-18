<?php

namespace Tests\Unit\Services;

use App\Services\NafService;
use Tests\Support\NafCorpus;
use Tests\TestCase;

/**
 * Test de caractérisation du classement NAF — le CONTRAT de la refonte.
 *
 * Fige ce que `NafService` répond aujourd'hui sur ~1 500 codes. Aucune phase de la refonte
 * n'a le droit de faire diverger ce snapshot sans justification validée : une erreur de
 * classement ne lève aucune exception, elle produit seulement des chiffres faux.
 *
 * Régénérer après un changement VOULU (et relire le diff avant de commiter) :
 *     NAF_GOLDEN_UPDATE=1 php artisan test --filter=NafGoldenTest
 */
class NafGoldenTest extends TestCase
{
    private const SNAPSHOT = __DIR__ . '/snapshots/naf_golden.json';

    private NafService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new NafService();
    }

    public function test_le_classement_naf_est_inchange(): void
    {
        $actual = $this->buildSnapshot();

        if (getenv('NAF_GOLDEN_UPDATE')) {
            $this->writeSnapshot($actual);
            $this->markTestSkipped('Snapshot régénéré (' . count($actual) . ' codes) — relire le diff git.');
        }

        $this->assertFileExists(
            self::SNAPSHOT,
            'Snapshot absent. Générer avec : NAF_GOLDEN_UPDATE=1 php artisan test --filter=NafGoldenTest'
        );

        $expected = json_decode(file_get_contents(self::SNAPSHOT), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(
            array_keys($expected),
            array_keys($actual),
            'Le corpus a changé de composition — golden et corpus doivent évoluer ensemble.'
        );

        $diffs = [];
        foreach ($expected as $code => $ref) {
            if ($actual[$code] !== $ref) {
                $diffs[] = sprintf(
                    "  %-12s attendu %s\n               obtenu  %s",
                    $code,
                    json_encode($ref, JSON_UNESCAPED_UNICODE),
                    json_encode($actual[$code], JSON_UNESCAPED_UNICODE)
                );
            }
        }

        $this->assertSame([], $diffs, sprintf(
            "%d code(s) sur %d ont changé de classement :\n%s",
            count($diffs),
            count($expected),
            implode("\n", array_slice($diffs, 0, 20)) . (count($diffs) > 20 ? "\n  … (" . (count($diffs) - 20) . ' autres)' : '')
        ));
    }

    /** Le corpus doit couvrir TOUS les préfixes déclarés, sinon il ne protège pas ce qu'on croit. */
    public function test_le_corpus_couvre_tous_les_prefixes_declares(): void
    {
        $codes = array_map(fn ($c) => str_replace('.', '', $c), NafCorpus::codes());

        $nonCouverts = [];
        foreach (config('naf.familles', []) as $famille => $definition) {
            // Les préfixes sont indexés par millésime — on aplatit tous les millésimes déclarés.
            foreach (array_merge(...array_values($definition['prefixes'] ?: [[]])) as $prefix) {
                $atteint = false;
                foreach ($codes as $code) {
                    if (str_starts_with($code, $prefix)) {
                        $atteint = true;
                        break;
                    }
                }
                if (! $atteint) {
                    $nonCouverts[] = "{$prefix} ({$famille})";
                }
            }
        }

        $this->assertSame([], $nonCouverts, 'Préfixes déclarés mais jamais testés : ' . implode(', ', $nonCouverts));
    }

    /**
     * @return array<string, array{libelle: string, division: string, famille: string, couleur: string, score: int}>
     */
    private function buildSnapshot(): array
    {
        $snapshot = [];

        foreach (NafCorpus::all() as $code) {
            $slug = $this->service->familleSlug($code);

            $snapshot[$code] = [
                'libelle'  => $this->service->getLibelle($code),
                'division' => $this->service->divisionLabel($code),
                'court'    => $this->service->shortLabel($code),
                // `famille` reste le LIBELLÉ : c'est ce que l'utilisateur voit, donc ce que le
                // golden doit protéger. Le slug est ajouté à côté, il n'a pas d'existence à l'écran.
                'famille'  => $this->service->familleLabel($slug),
                'slug'     => $slug,
                'couleur'  => $this->service->familleColor($slug),
                'score'    => $this->service->scoreValue($code),
            ];
        }

        // `divisionLabel` privilégie l'ape_label fourni par la BDD — chemin jamais emprunté en
        // pratique (companies.ape_label est NULL à 99,9 %), donc jamais couvert sans ce cas.
        $snapshot['__ape_label__'] = [
            'libelle'  => $this->service->getLibelle('47.11Z'),
            'division' => $this->service->divisionLabel('47.11Z', 'Libellé fourni par SIRENE'),
            'court'    => $this->service->shortLabel('47.11Z'),
            'famille'  => $this->service->familleLabelForCode('47.11Z'),
            'slug'     => $this->service->familleSlug('47.11Z'),
            'couleur'  => $this->service->familleColor('slug_inexistant'),
            'score'    => $this->service->scoreValue('47.11Z'),
        ];

        return $snapshot;
    }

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
