<?php

namespace App\Domaines\MisesEnVente\Regles;

/**
 * Ce que le contrôle écrit sur une annonce (ADR-017, R69, R71, R73), lu par l'écriture et par la
 * comparaison avec l'ancien code. Une annonce d'une source qui n'est plus relevée passe inactive, le
 * reste inchangé. Une autre est active si sa page est en ligne, sans SIREN (offres anonymes) et avec
 * le département lu dans son adresse.
 */
final class ControleDeLAnnonce
{
    /**
     * @param  bool|null  $enLigne  la page de l'annonce est en ligne ; null pour une source arrêtée, qui ne se relit pas
     * @return array{is_active: bool, siren?: null, siren_confidence?: null, siren_resolved_at?: null, departement?: string|null}
     */
    public static function champs(string $source, ?string $adresse, ?bool $enLigne): array
    {
        if (! SourcesAnnonces::estRelevee($source) || $enLigne === null) {
            return ['is_active' => false];
        }

        return [
            'is_active' => $enLigne,
            'siren' => null,
            'siren_confidence' => null,
            'siren_resolved_at' => null,
            'departement' => $adresse === null ? null : AnnonceTransentreprise::departement($adresse),
        ];
    }
}
