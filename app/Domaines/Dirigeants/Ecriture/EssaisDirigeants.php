<?php

namespace App\Domaines\Dirigeants\Ecriture;

use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Models\RneEntreprise;
use Carbon\CarbonInterface;

/**
 * Date les essais sans résultat d'un SIREN : le RNE l'ignore, ou la Recherche d'entreprises ne le
 * rend pas. Une tâche ne le réessaie qu'après 30 jours (ADR-015, R40).
 */
final class EssaisDirigeants
{
    /**
     * @throws SirenInvalide
     */
    public static function rneIntrouvable(string $siren, CarbonInterface $le): void
    {
        self::dater($siren, 'rne_introuvable_le', $le);
    }

    /**
     * @throws SirenInvalide
     */
    public static function annuaireEssaye(string $siren, CarbonInterface $le): void
    {
        self::dater($siren, 'annuaire_essai_le', $le);
    }

    private static function dater(string $siren, string $colonne, CarbonInterface $le): void
    {
        $siren = Rattachement::valider($siren);

        $ligne = RneEntreprise::query()->firstOrNew(['siren' => $siren]);
        $ligne->company_id ??= Rattachement::correspondances([$siren])[$siren] ?? null;
        $ligne->{$colonne} = $le;
        $ligne->save();
    }
}
