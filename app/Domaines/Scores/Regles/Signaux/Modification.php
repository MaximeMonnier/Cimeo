<?php

namespace App\Domaines\Scores\Regles\Signaux;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Une annonce de modification publiée au BODACC, réduite à sa date et au texte de ses modifications
 * générales (`modificationsgenerales`, en minuscules) : seul ce champ dit ce qui a changé (R53).
 */
final readonly class Modification
{
    /** Les changements lus par les signaux datent de moins de deux ans. */
    public const FENETRE_EN_MOIS = 24;

    public function __construct(public CarbonInterface $le, public string $texte) {}

    /**
     * @param  iterable<self>  $modifications
     * @return list<self> celles parues dans les deux ans qui précèdent `$au`, jamais après
     */
    public static function recentes(iterable $modifications, CarbonImmutable $au): array
    {
        $recentes = [];

        foreach ($modifications as $modification) {
            if ($modification->le->lessThanOrEqualTo($au->endOfDay()) && $modification->le->greaterThan($au->subMonths(self::FENETRE_EN_MOIS)->endOfDay())) {
                $recentes[] = $modification;
            }
        }

        return $recentes;
    }

    /**
     * @param  list<string>  $mots
     */
    public function cite(array $mots): bool
    {
        foreach ($mots as $mot) {
            if (str_contains($this->texte, $mot)) {
                return true;
            }
        }

        return false;
    }
}
