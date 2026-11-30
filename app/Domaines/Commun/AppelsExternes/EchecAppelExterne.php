<?php

namespace App\Domaines\Commun\AppelsExternes;

use RuntimeException;
use Throwable;

/**
 * Réponse refusée ou mal formée, ou erreur réseau : jamais une valeur vide (règle 2 de l'ADR-010).
 */
final class EchecAppelExterne extends RuntimeException
{
    public function __construct(
        public readonly string $service,
        public readonly ?int $statut,
        public readonly string $motif,
        ?Throwable $precedente = null,
    ) {
        parent::__construct("Appel externe en échec ({$service}) : {$motif}", 0, $precedente);
    }

    /**
     * Service indisponible (aucune réponse, limite atteinte, 429 ou 5xx), et non refus d'une
     * demande précise (autre 4xx, réponse mal formée) : seule une panne arrête une tâche.
     */
    public function estUnePanne(): bool
    {
        return $this->statut === null || $this->statut === 429 || $this->statut >= 500;
    }

    /**
     * Relance une panne : une boucle de l'ancien code qui rattrape toute erreur s'arrête ainsi
     * au lieu de rappeler un service qui ne répond plus. Toute autre erreur est laissée à l'appelant.
     *
     * @throws self
     */
    public static function arreterSurPanne(Throwable $erreur): void
    {
        if ($erreur instanceof self && $erreur->estUnePanne()) {
            throw $erreur;
        }
    }
}
