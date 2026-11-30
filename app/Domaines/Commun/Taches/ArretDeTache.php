<?php

namespace App\Domaines\Commun\Taches;

use Throwable;

/**
 * Erreur qui arrête le passage d'une tâche d'un coup, au lieu de compter parmi les échecs d'une
 * ligne : le service est coupé, essayer les lignes suivantes ne ferait que l'insister. La tâche
 * en compte un échec, la position reste avant la ligne en cours, le passage suivant la relit.
 */
interface ArretDeTache extends Throwable {}
