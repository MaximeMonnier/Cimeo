<?php

namespace App\Domaines\Dirigeants\Ecriture;

use App\Domaines\Commun\Provenance\Provenance;
use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Dirigeants\Regles\FicheRne;
use App\Models\Company;
use App\Models\CompanyOfficer;
use App\Models\RneEntreprise;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Seul code du domaine qui écrit les colonnes des dirigeants, du capital et de l'opposition
 * d'après une fiche du RNE (règle 1 de l'ADR-010, ADR-015). Un mandat absent d'une fiche relue
 * est fermé, jamais supprimé : la table est l'historique (règle 3).
 */
final class EcritureDirigeants
{
    public const SOURCE = 'rne';

    /** Sources dont un mandat actif se ferme dès qu'un mandat `rne` est écrit : une personne n'y figure qu'une fois. */
    private const SOURCES_REMPLACEES = ['recherche_entreprises', 'annuaire', 'inpi', 'inpi_formalites', 'pappers'];

    /**
     * Tout ou rien : une erreur laisse le SIREN comme avant.
     *
     * @throws SirenInvalide
     */
    public static function ecrire(string $siren, FicheRne $fiche, CarbonInterface $le): void
    {
        $siren = Rattachement::valider($siren);

        DB::transaction(function () use ($siren, $fiche, $le): void {
            $entrepriseId = Rattachement::correspondances([$siren])[$siren] ?? null;

            MandatsDuSiren::synchroniser($siren, $entrepriseId, self::SOURCE, $fiche->mandats, $le);

            if ($fiche->mandats !== []) {
                CompanyOfficer::query()
                    ->where('siren', $siren)
                    ->where('is_active', true)
                    ->whereIn('source', self::SOURCES_REMPLACEES)
                    ->update(['is_active' => false, 'removal_date' => $le->toDateString(), 'dirigeants_maj_le' => $le]);
            }

            self::ecrireCapital($siren, $entrepriseId, $fiche, $le);
        });
    }

    private static function ecrireCapital(string $siren, ?int $entrepriseId, FicheRne $fiche, CarbonInterface $le): void
    {
        $ligne = RneEntreprise::query()->firstOrNew(['siren' => $siren]);
        $ligne->company_id = $entrepriseId ?? $ligne->company_id;
        $ligne->rne_introuvable_le = null;

        Provenance::ecrire($ligne, 'rne', [
            'capital' => $fiche->capital,
            'devise_capital' => $fiche->devise,
            'opposition_prospection' => $fiche->opposition,
        ], self::SOURCE, $le);

        if ($entrepriseId !== null) {
            Provenance::ecrire(Company::withTrashed()->findOrFail($entrepriseId), 'rne', ['capital' => $fiche->capital], self::SOURCE, $le);
        }
    }
}
