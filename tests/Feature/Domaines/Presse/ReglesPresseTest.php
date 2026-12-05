<?php

use App\Domaines\Presse\Regles\DatePublication;
use App\Domaines\Presse\Regles\FluxDePresse;
use App\Domaines\Presse\Regles\TitreNormalise;
use Carbon\CarbonImmutable;

/**
 * Règles de la veille presse : titre comparable, date d'un article, flux relevés (ADR-017).
 */
test('le titre normalisé ignore la casse, les accents, la ponctuation et les espaces en trop', function (): void {
    expect(TitreNormalise::de('  L’État : « Rachat »  !'))->toBe('l etat rachat')
        ->and(TitreNormalise::de('Café-Olf, 2026'))->toBe(TitreNormalise::de('cafe olf 2026'))
        ->and(TitreNormalise::de('…'))->toBe('');
});

test('la date d\'un article est celle de sa publication, sans dépasser le jour de la collecte', function (): void {
    $collecte = CarbonImmutable::parse('2026-12-05 10:00:00', 'UTC');

    expect(DatePublication::choisir(CarbonImmutable::parse('2025-03-03 20:30:00', 'UTC'), $collecte)->toDateString())->toBe('2025-03-03')
        // 23 h 30 UTC est déjà le lendemain à Paris : le jour de l'article est celui de la France.
        ->and(DatePublication::choisir(CarbonImmutable::parse('2025-03-03 23:30:00', 'UTC'), $collecte)->toDateString())->toBe('2025-03-04')
        ->and(DatePublication::choisir(null, $collecte)->toDateString())->toBe('2026-12-05')
        ->and(DatePublication::choisir(CarbonImmutable::parse('2026-12-06 01:00:00', 'UTC'), $collecte)->toDateString())->toBe('2026-12-05')
        ->and(DatePublication::estAncien(CarbonImmutable::parse('2025-12-04', 'UTC'), $collecte))->toBeTrue()
        ->and(DatePublication::estAncien(CarbonImmutable::parse('2025-12-05', 'UTC'), $collecte))->toBeFalse()
        // Le jour tel que `choisir()` le rend, début de journée à Paris : 365 jours avant la collecte n'est pas ancien.
        ->and(DatePublication::estAncien(DatePublication::choisir(CarbonImmutable::parse('2025-12-05 09:00', 'Europe/Paris'), $collecte), $collecte))->toBeFalse();
});

test('les cinq flux de l\'ancien code sont gardés, en https', function (): void {
    expect(array_keys(FluxDePresse::FLUX))->toBe(['latribune', 'google_news_ma', 'google_news_opa', 'google_news_pme', 'maddyness'])
        ->and(array_filter(FluxDePresse::FLUX, fn (string $adresse): bool => ! str_starts_with($adresse, 'https://')))->toBe([]);
});
