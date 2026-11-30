<?php

namespace App\Domaines\Commun\AppelsExternes\InpiFichiers;

use RuntimeException;

/**
 * Une archive de stock, ou l'une de ses entrées, qui ne s'ouvre pas : distincte d'une erreur de
 * base, qu'une tâche ne doit pas sauter.
 */
final class ArchiveIllisible extends RuntimeException {}
