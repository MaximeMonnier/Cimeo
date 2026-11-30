<?php

namespace App\Domaines\Commun\AppelsExternes\Economie;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Fiche du jeu des ratios financiers BCE / INPI : sa date de dernière mise à jour dit si le jeu
 * a changé depuis le dernier chargement.
 */
final class LireJeu extends Request
{
    public const CHAMP_ATTENDU = 'metas.default.modified';

    protected Method $method = Method::GET;

    public function resolveEndpoint(): string
    {
        return '/catalog/datasets/'.EconomieConnecteur::JEU;
    }
}
