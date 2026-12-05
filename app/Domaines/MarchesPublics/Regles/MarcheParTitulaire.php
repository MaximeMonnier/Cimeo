<?php

namespace App\Domaines\MarchesPublics\Regles;

use Carbon\CarbonImmutable;

/**
 * Le marché d'un titulaire, fondu des lignes qui portent le même `(uid, siren)` : sa version initiale
 * et ses modifications (R66). Le montant, la durée, l'objet et l'acheteur sont ceux de la ligne au plus
 * grand `modification_id` (la dernière lue à égalité) ; la date de notification, celle de la première
 * ligne lue qui en porte une ; la fin estimée, la notification plus la durée.
 */
final class MarcheParTitulaire
{
    /**
     * @param  array<string, mixed>|null  $present  le marché déjà fondu, null à la première ligne de la clé
     * @return array{uid: string, siren: string, montant: float|null, duree_mois: int|null, date_notification: string|null, date_fin_estimee: string|null, objet: string|null, acheteur_siret: string|null, modification_id: int}
     */
    public static function fondre(?array $present, LigneMarche $ligne): array
    {
        $derniere = $present === null || $ligne->modificationId >= $present['modification_id'];

        $notification = $present['date_notification'] ?? $ligne->dateNotification;
        $duree = $derniere ? $ligne->dureeMois : $present['duree_mois'];

        return [
            'uid' => $ligne->uid,
            'siren' => $ligne->siren,
            'montant' => $derniere ? $ligne->montant : $present['montant'],
            'duree_mois' => $duree,
            'date_notification' => $notification,
            'date_fin_estimee' => self::fin($notification, $duree),
            'objet' => $derniere ? $ligne->objet : $present['objet'],
            'acheteur_siret' => $derniere ? $ligne->acheteurSiret : $present['acheteur_siret'],
            'modification_id' => $derniere ? $ligne->modificationId : $present['modification_id'],
        ];
    }

    private static function fin(?string $notification, ?int $duree): ?string
    {
        if ($notification === null || $duree === null) {
            return null;
        }

        return CarbonImmutable::parse($notification)->addMonthsNoOverflow($duree)->toDateString();
    }
}
