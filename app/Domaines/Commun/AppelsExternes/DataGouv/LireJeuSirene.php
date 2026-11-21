<?php

namespace App\Domaines\Commun\AppelsExternes\DataGouv;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Fiche du jeu « Base Sirene des entreprises et de leurs établissements », ressources comprises.
 */
final class LireJeuSirene extends Request
{
    public const CHAMP_ATTENDU = 'resources';

    protected Method $method = Method::GET;

    public function resolveEndpoint(): string
    {
        return 'datasets/base-sirene-des-entreprises-et-de-leurs-etablissements-siren-siret/';
    }
}
