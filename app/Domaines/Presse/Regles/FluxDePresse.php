<?php

namespace App\Domaines\Presse\Regles;

/**
 * Les flux relevés (ADR-017). La clé est l'identifiant écrit dans `ma_news.source`.
 *
 * Google News regroupe Les Échos, Le Figaro et d'autres titres dans un seul flux public. Sources
 * essayées puis écartées, à ne pas rétablir : BFM Business (une page HTML, pas un flux), L'Usine
 * nouvelle (bloquée par Cloudflare), Les Échos (refuse les clients qui ne sont pas un navigateur),
 * Challenges (flux généraliste, rien d'exploitable) et Fusions & Acquisitions (articles d'analyse).
 */
final class FluxDePresse
{
    public const FLUX = [
        'latribune' => 'https://www.latribune.fr/rss/rubriques/entreprises.html',
        'google_news_ma' => 'https://news.google.com/rss/search?q=acquisition+fusion+cession+rachat+entreprise+france&hl=fr&gl=FR&ceid=FR:fr',
        'google_news_opa' => 'https://news.google.com/rss/search?q=OPA+offre+publique+achat+bourse+france&hl=fr&gl=FR&ceid=FR:fr',
        'google_news_pme' => 'https://news.google.com/rss/search?q=reprise+cession+acquisition+PME+ETI+france&hl=fr&gl=FR&ceid=FR:fr',
        'maddyness' => 'https://www.maddyness.com/feed/',
    ];
}
