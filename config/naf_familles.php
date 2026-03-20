<?php

/**
 * @deprecated Ce fichier est conservé uniquement pour référence historique.
 *
 * Son contenu a été fusionné dans config/naf.php (v1.6.0).
 * Utiliser désormais :
 *   config('naf.familles')           → familles M&A
 *   config('naf.couleurs')           → couleurs hex
 *   config('naf.divisions')          → labels divisions
 *   app(NafService::class)->famille() → classification d'un code NAF
 *
 * Ce fichier peut être supprimé une fois que tous les éventuels appels à
 * config('naf_familles.*') ont été vérifiés absents du codebase.
 */

// Redirection transparente vers config/naf.php pour éviter toute régression
// Note : on ne peut pas appeler config() depuis un fichier de config (ordre de chargement
// non garanti, incompatible avec config:cache). On inclut directement naf.php.
$naf = require __DIR__ . '/naf.php';

return [
    'familles' => $naf['familles'] ?? [],
    'couleurs' => $naf['couleurs'] ?? [],
];
