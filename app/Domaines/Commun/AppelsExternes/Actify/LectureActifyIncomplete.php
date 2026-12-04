<?php

namespace App\Domaines\Commun\AppelsExternes\Actify;

use RuntimeException;

/**
 * Plan de site d'Actify absent ou illisible : la liste des fiches serait incomplète.
 */
final class LectureActifyIncomplete extends RuntimeException {}
