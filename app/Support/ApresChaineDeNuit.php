<?php

namespace App\Support;

use App\Models\CronRun;
use Illuminate\Support\Facades\Date;

/**
 * Quand relancer un réchauffage qui doit suivre la chaîne de nuit (`taches:enchainer nuit`, 01:15), dont la fin varie
 * d'une nuit à l'autre (après 10:00 certaines nuits, au-delà de 11:37 le 2026-12-04, #576) : une heure fixe passerait
 * avant elle. Planifié tous les quarts d'heure sous cette condition, le réchauffage part une fois après chaque fin de
 * chaîne, et au moins toutes les 24 h, sous le TTL de 26 h de ses clés. Les fins se lisent dans `cron_runs`, où
 * `RecordCronRun` écrit chaque tâche planifiée à la fin de son exécution.
 */
final class ApresChaineDeNuit
{
    private const CHAINE = 'taches:enchainer';

    private const HEURES_SANS_RECHAUFFAGE = 24;

    /**
     * Vrai quand la chaîne a fini depuis le dernier réchauffage réussi de `$commande`, ou qu'aucun n'a réussi depuis
     * 24 h. Un réchauffage en échec ne compte pas : il repart au quart d'heure suivant.
     */
    public static function aRelancer(string $commande): bool
    {
        $dernierRechauffage = CronRun::query()->where('command', $commande)->where('status', 'success')->max('ran_at');

        if ($dernierRechauffage === null) {
            return true;
        }

        $rechauffage = Date::parse($dernierRechauffage);
        $derniereChaine = CronRun::query()->where('command', self::CHAINE)->max('ran_at');

        return $rechauffage->lessThan(Date::now()->subHours(self::HEURES_SANS_RECHAUFFAGE))
            || ($derniereChaine !== null && Date::parse($derniereChaine)->greaterThan($rechauffage));
    }
}
