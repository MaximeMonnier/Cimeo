<?php

namespace App\Domaines\Dirigeants\Ecriture;

use App\Domaines\Dirigeants\Regles\DirigeantPrincipal;
use App\Models\BodaccScan;
use App\Models\CompanyOfficer;
use App\Models\RneEntreprise;
use Carbon\CarbonInterface;

/**
 * Rend au registre des annonces (`bodacc_scan`) le dirigeant principal et le capital de chaque
 * SIREN (ADR-015), sans appel : `nom_dirigeant`, `fonction_dirigeant`, `date_naissance_dirigeant`,
 * `capital_social` et leur date `inpi_enriched_at`, qui garde son nom pour ses lecteurs. Sans
 * dirigeant principal (un liquidateur seul, un conseil), les colonnes du dirigeant s'écrivent vides.
 */
final class RegistreDirigeants
{
    /**
     * @param  list<string>  $sirens
     * @return int le nombre de lignes du registre écrites
     */
    public static function ecrire(array $sirens, CarbonInterface $le): int
    {
        if ($sirens === []) {
            return 0;
        }

        $mandats = CompanyOfficer::query()->whereIn('siren', $sirens)->where('is_active', true)->get()->groupBy('siren');
        $capitaux = RneEntreprise::query()->whereIn('siren', $sirens)->pluck('capital', 'siren');
        $ecrites = 0;

        foreach ($sirens as $siren) {
            $principal = DirigeantPrincipal::parmi($mandats->get($siren, []));

            $ecrites += BodaccScan::query()->where('siren', $siren)->update([
                'nom_dirigeant' => $principal?->name,
                'fonction_dirigeant' => $principal === null ? null : mb_substr((string) $principal->role, 0, 100),
                'date_naissance_dirigeant' => $principal?->birth_date?->format('Y-m'),
                'capital_social' => $capitaux->get($siren),
                'inpi_enriched_at' => $le,
            ]);
        }

        return $ecrites;
    }
}
