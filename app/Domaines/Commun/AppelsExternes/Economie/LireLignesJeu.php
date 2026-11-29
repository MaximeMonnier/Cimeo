<?php

namespace App\Domaines\Commun\AppelsExternes\Economie;

use LogicException;
use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Les lignes du jeu des ratios d'un SIREN (tous ses exercices), par l'API des enregistrements : au
 * plus 100, dont les 100 plus récents si le SIREN en a davantage.
 */
final class LireLignesJeu extends Request
{
    public const LIGNES_AU_PLUS = 100;

    protected Method $method = Method::GET;

    /**
     * @param  list<string>  $champs
     */
    public function __construct(
        private readonly string $siren,
        private readonly array $champs,
    ) {
        if (preg_match('/^\d{9}$/', $siren) !== 1) {
            throw new LogicException("SIREN mal formé : {$siren}.");
        }
    }

    public function resolveEndpoint(): string
    {
        return '/catalog/datasets/'.EconomieConnecteur::JEU.'/records';
    }

    /**
     * @return array<string, int|string>
     */
    protected function defaultQuery(): array
    {
        return [
            'select' => implode(',', $this->champs),
            // Le constructeur n'admet que neuf chiffres : aucun guillemet à échapper.
            'where' => "siren=\"{$this->siren}\"",
            'order_by' => 'date_cloture_exercice desc',
            'limit' => self::LIGNES_AU_PLUS,
        ];
    }
}
