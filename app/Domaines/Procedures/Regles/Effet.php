<?php

namespace App\Domaines\Procedures\Regles;

/**
 * Ce qu'un jugement change à la procédure de l'entreprise (ADR-012).
 */
final readonly class Effet
{
    public const OUVERTURE = 'ouverture';

    public const CONVERSION = 'conversion';

    public const RESOLUTION = 'resolution';

    public const PLAN = 'plan';

    public const FIN = 'fin';

    public const RETRACTATION = 'retractation';

    public const SANS_EFFET = 'sans_effet';

    /**
     * @param  self::OUVERTURE|self::CONVERSION|self::RESOLUTION|self::PLAN|self::FIN|self::RETRACTATION|self::SANS_EFFET  $sorte
     * @param  Etat::SAUVEGARDE|Etat::REDRESSEMENT|Etat::LIQUIDATION|null  $type
     */
    public function __construct(
        public string $sorte,
        public ?string $type = null,
    ) {}

    /**
     * Le jugement change l'état de la procédure (`EtatProcedure`, `MiseEnVenteJudiciaire`).
     */
    public function fixeLEtat(): bool
    {
        return $this->sorte !== self::SANS_EFFET;
    }

    /**
     * @return 'liquidation'|'judicial_recovery'|'safeguard'|'other' valeur de `bodacc_announcements.category`
     */
    public function categorie(): string
    {
        return match ($this->type) {
            Etat::LIQUIDATION => 'liquidation',
            Etat::REDRESSEMENT => 'judicial_recovery',
            Etat::SAUVEGARDE => 'safeguard',
            default => 'other',
        };
    }
}
