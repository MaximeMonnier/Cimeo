<?php

use App\Domaines\Scores\Regles\ScoreVendeur;
use Tests\Support\SchemaEnum;

/*
 * Les valeurs que le barème écrit sont celles des ENUM de `vendeur_scores` : MySQL tourne en mode strict, et
 * `INSERT IGNORE` stockerait une autre valeur vide (`CLAUDE.md`, § Données). Les ENUM se lisent dans les
 * migrations, jamais recopiés ici.
 */

test('les niveaux du barème sont ceux de l\'ENUM level', function (): void {
    $enum = SchemaEnum::values('vendeur_scores', 'level');
    $ecrits = array_values(array_unique(array_map(ScoreVendeur::niveau(...), range(0, ScoreVendeur::NOTE_MAX))));

    expect($ecrits)->toEqualCanonicalizing($enum)
        ->and(array_keys(ScoreVendeur::BORNES))->each->toBeIn($enum)
        ->and(ScoreVendeur::FAIBLE)->toBeIn($enum);
});

test('les confiances du barème sont celles de l\'ENUM confidence', function (): void {
    expect([ScoreVendeur::CONFIANCE_HAUTE, ScoreVendeur::CONFIANCE_MOYENNE, ScoreVendeur::CONFIANCE_BASSE])
        ->toEqualCanonicalizing(SchemaEnum::values('vendeur_scores', 'confidence'));
});
