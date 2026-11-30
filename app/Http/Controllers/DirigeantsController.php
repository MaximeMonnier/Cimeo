<?php

namespace App\Http\Controllers;

use App\Domaines\Commun\AppelsExternes\Annuaire\ChercherEntreprises;
use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Dirigeants\Portes\DirigeantsDuSiren;
use App\Http\Controllers\Concerns\ApiResponds;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

/**
 * Bouton « Dirigeants » des fiches entreprise, vendeur et cession (ADR-015) : une seule action
 * derrière les trois routes, qui remplacent les boutons Annuaire, INPI, Pappers et Infogreffe.
 */
final class DirigeantsController extends Controller
{
    use ApiResponds;

    public const MESSAGE_PANNE = 'Le registre des dirigeants ne répond pas, réessayez plus tard.';

    public function __invoke(string $siren, DirigeantsDuSiren $dirigeants): JsonResponse
    {
        try {
            $mandats = $dirigeants->rafraichir($siren);
        } catch (EchecAppelExterne $echec) {
            Log::error('Bouton Dirigeants : un service ne répond pas', [
                'siren' => $siren,
                'service' => $echec->service,
                'statut' => $echec->statut,
                'motif' => $echec->motif,
            ]);

            return $this->apiError(
                $echec->service === ChercherEntreprises::SERVICE ? ChercherEntreprises::MESSAGE_PANNE : self::MESSAGE_PANNE,
                503,
            );
        }

        if ($mandats === null) {
            return $this->apiError('SIREN inconnu du registre des dirigeants.', 404);
        }

        return $this->apiSuccess(
            ['dirigeants_lus_le' => DirigeantsDuSiren::lusLe($siren)],
            $mandats->isEmpty() ? 'Aucun dirigeant en fonction.' : 'Dirigeants mis à jour.',
        );
    }
}
