<?php

namespace App\Domaines\Procedures\Regles;

use Carbon\CarbonInterface;

/**
 * État de la procédure d'une entreprise, déduit de ses annonces (ADR-012).
 */
final readonly class Etat
{
    public const EN_COURS = 'en_cours';

    public const SOUS_PLAN = 'sous_plan';

    public const CLOSE = 'close';

    public const SAUVEGARDE = 'sauvegarde';

    public const REDRESSEMENT = 'redressement';

    public const LIQUIDATION = 'liquidation';

    public const INCONNU = 'inconnu';

    /**
     * @param  self::EN_COURS|self::SOUS_PLAN|self::CLOSE|null  $valeur  null : aucune annonce de la famille
     * @param  self::SAUVEGARDE|self::REDRESSEMENT|self::LIQUIDATION|self::INCONNU|null  $type
     * @param  CarbonInterface|null  $date  date du jugement qui fixe l'état, sinon sa parution
     */
    public function __construct(
        public ?string $valeur,
        public ?string $type,
        public ?CarbonInterface $date,
    ) {}

    public static function vide(): self
    {
        return new self(null, null, null);
    }
}
