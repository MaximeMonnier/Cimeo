<?php

namespace App\Domaines\Commun\AppelsExternes\Flux;

use RuntimeException;

/**
 * Réponse réussie d'un flux dont le corps n'est ni un RSS ni un Atom : la liste des entrées
 * serait incomplète, et une liste vide passerait pour un flux sans nouveauté.
 */
final class FluxIllisible extends RuntimeException {}
