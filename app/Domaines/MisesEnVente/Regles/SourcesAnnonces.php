<?php

namespace App\Domaines\MisesEnVente\Regles;

/**
 * Les sources d'annonces (ADR-017, décision de l'étude #628 du 2026-12-06). La clé est la valeur
 * écrite dans `listings.source`.
 *
 * Seul Transentreprise est relevé : des PME saines à vendre, anonymes. Le JAL (annonces-legales.fr)
 * et le Greffe (lelegaliste.fr) ne publient aucune entreprise entière à vendre, seulement des ventes
 * de fonds et des dissolutions déjà publiées au BODACC : leur relevé s'arrête, et le contrôle passe
 * inactives leurs annonces encore actives.
 */
final class SourcesAnnonces
{
    public const TRANSENTREPRISE = 'transentreprise';

    /** Sources relevées et le flux de chacune. */
    public const SOURCES = [
        self::TRANSENTREPRISE => 'https://www.transentreprise.com/rss/offre',
    ];

    /**
     * Sources d'annonces légales de l'ancien relevé, plus relevées : `has_official_listing` les lit
     * encore, l'écran le montrant jusqu'à la phase I.
     */
    public const OFFICIELLES = ['jal', 'greffe'];

    public static function estRelevee(string $source): bool
    {
        return array_key_exists($source, self::SOURCES);
    }
}
