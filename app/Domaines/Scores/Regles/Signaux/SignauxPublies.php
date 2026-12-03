<?php

namespace App\Domaines\Scores\Regles\Signaux;

use App\Domaines\Commun\Regles\MotsDeDirection;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Les modifications publiées au BODACC dans les deux ans qui précèdent `$au`, comptées et classées pour les écrans
 * (`vendeur_potentiels`) : leur nombre, la date de la dernière et les types qu'elles touchent, du plus récent au plus
 * ancien. Règle pure.
 */
final readonly class SignauxPublies
{
    public const DIRECTION = 'direction';

    public const CAPITAL = 'capital';

    public const SIEGE = 'siege';

    public const ACTIVITE = 'activite';

    public const AUTRE = 'autre';

    /**
     * @param  list<string>  $types  sans doublon, le type de la modification la plus récente en premier
     */
    public function __construct(public int $nombre, public ?CarbonInterface $dernier, public array $types) {}

    /**
     * @param  iterable<Modification>  $modifications
     */
    public static function de(iterable $modifications, CarbonImmutable $au): self
    {
        $recentes = Modification::recentes($modifications, $au);

        // Tri stable : à date égale, l'ordre de lecture est gardé.
        usort($recentes, fn (Modification $a, Modification $b): int => $b->le <=> $a->le);

        $types = [];

        foreach ($recentes as $modification) {
            $types[self::type($modification)] = true;
        }

        return new self(count($recentes), $recentes[0]->le ?? null, array_keys($types));
    }

    /**
     * Le premier type qui convient : direction, capital, siège, activité, sinon autre.
     */
    public static function type(Modification $modification): string
    {
        return match (true) {
            MotsDeDirection::dans($modification->texte) => self::DIRECTION,
            $modification->cite(ChangementDeCapital::MOTS) => self::CAPITAL,
            $modification->cite(ChangementDeSiege::MOTS) => self::SIEGE,
            $modification->cite(['activit']) => self::ACTIVITE,
            default => self::AUTRE,
        };
    }
}
