<?php

namespace App\Domaines\Commun\AppelsExternes\Bodacc;

use RuntimeException;

/**
 * Le BODACC a répondu, mais les annonces lues d'un jour et d'une famille ne sont pas toutes celles
 * qu'il annonce : un département au-dessus de 10000 annonces, ou un compte lu différent de `nhits`.
 * Le jour n'est pas couvert (ADR-012, § Lecture).
 */
final class LectureBodaccIncomplete extends RuntimeException {}
