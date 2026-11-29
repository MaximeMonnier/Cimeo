<?php

namespace App\Domaines\Commun\AppelsExternes\Rne;

use App\Domaines\Commun\Taches\ArretDeTache;
use RuntimeException;
use Throwable;

/**
 * L'INPI refuse en 401 une session qui vient de se reconnecter : après environ 250 appels, il
 * coupe l'accès une heure (#470). La tâche s'arrête, le reste attend le passage suivant.
 */
final class CoupureRne extends RuntimeException implements ArretDeTache
{
    public function __construct(?Throwable $precedente = null)
    {
        parent::__construct('Coupure du RNE : refus en 401 malgré la reconnexion, passage arrêté.', 0, $precedente);
    }
}
