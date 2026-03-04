<?php

/**
 * Mapping NAF → Famille sectorielle pour le Module Cessions.
 *
 * Priorité d'évaluation : dans l'ordre du tableau, premier match gagne.
 * Chaque règle définit :
 *   - 'famille'    : libellé affiché
 *   - 'condition'  : callable PHP(string $code_naf): bool
 *
 * Ce fichier sert de documentation. La classification SQL utilisée dans le
 * controller est une traduction CASE WHEN de ces règles pour les requêtes DB.
 */
return [

    // Priorité des familles (ordre décroissant d'importance)
    'familles' => [
        'Restauration & CHR'          => ['55', '56'],
        'Commerce alimentaire'        => ['471', '472'],
        'Commerce non alimentaire'    => ['47'],     // reste du 47xx
        'Artisanat & Services'        => ['81', '95', '96'],
        'BTP & Construction'          => ['41', '42', '43'],
        'Santé & Pharmacie'           => ['4773', '86'],
        'Transport & Logistique'      => ['49', '52'],
        'Immobilier'                  => ['68'],
        'Autres / Non classé'         => [],         // catch-all + NULL
    ],

    // Couleurs associées (utilisées côté frontend)
    'couleurs' => [
        'Restauration & CHR'          => '#f59e0b',  // amber
        'Commerce alimentaire'        => '#0ea5e9',  // sky
        'Commerce non alimentaire'    => '#6366f1',  // indigo
        'Artisanat & Services'        => '#8b5cf6',  // violet
        'BTP & Construction'          => '#f97316',  // orange
        'Santé & Pharmacie'           => '#ec4899',  // pink
        'Transport & Logistique'      => '#06b6d4',  // cyan
        'Immobilier'                  => '#eab308',  // yellow
        'Autres / Non classé'         => '#94a3b8',  // slate
    ],

];
