<?php

namespace App\Domaines\Procedures\Regles;

use App\Models\BodaccAnnouncement;
use Carbon\CarbonInterface;

/**
 * Les événements de la chronologie d'une entreprise, un par jugement qui change sa procédure
 * (ADR-012).
 */
final class Chronologie
{
    private const SOURCE = 'bodacc';

    /**
     * @param  iterable<BodaccAnnouncement>  $annonces
     * @return list<array{event_type: string, event_date: CarbonInterface, details: string|null, source: string, bodacc_announcement_id: int}>
     */
    public static function evenements(iterable $annonces): array
    {
        $evenements = [];

        foreach (EtatProcedure::annoncesDeLaFamille($annonces) as $annonce) {
            $type = self::typeEvenement(NatureJugement::effet($annonce->nature_jugement, $annonce->complement_jugement));

            if ($type === null) {
                continue;
            }

            $date = EtatProcedure::dateDuJugement($annonce);

            // `procedure_timeline.event_date` est NOT NULL : une annonce sans aucune date n'a pas d'événement.
            if ($date === null) {
                continue;
            }

            // Un jugement republié (rectificatif) reste un événement, lié à sa dernière annonce.
            $evenements[$type.'|'.$date->toDateString()] = [
                'event_type' => $type,
                'event_date' => $date,
                'details' => $annonce->nature_jugement,
                'source' => self::SOURCE,
                'bodacc_announcement_id' => $annonce->id,
            ];
        }

        return array_values($evenements);
    }

    /**
     * @return string|null valeur de `procedure_timeline.event_type` ; null : aucun événement
     */
    private static function typeEvenement(Effet $effet): ?string
    {
        return match ($effet->sorte) {
            Effet::OUVERTURE => match ($effet->type) {
                Etat::LIQUIDATION => 'liquidation_judgment',
                Etat::REDRESSEMENT => 'recovery_judgment',
                Etat::SAUVEGARDE => 'safeguard_judgment',
                default => 'procedure_opening',
            },
            Effet::CONVERSION => 'procedure_conversion',
            Effet::RESOLUTION => 'plan_termination',
            Effet::PLAN => 'plan_adoption',
            Effet::FIN => 'procedure_closure',
            Effet::RETRACTATION => 'other',
            Effet::SANS_EFFET => null,
        };
    }
}
