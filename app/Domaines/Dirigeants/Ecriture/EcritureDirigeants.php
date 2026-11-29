<?php

namespace App\Domaines\Dirigeants\Ecriture;

use App\Domaines\Commun\Provenance\Provenance;
use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Dirigeants\Regles\FicheRne;
use App\Domaines\Dirigeants\Regles\Mandat;
use App\Models\Company;
use App\Models\CompanyOfficer;
use App\Models\RneEntreprise;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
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

            self::ecrireMandats($siren, $entrepriseId, $fiche, $le);
            self::ecrireCapital($siren, $entrepriseId, $fiche, $le);
        });
    }

    private static function ecrireMandats(string $siren, ?int $entrepriseId, FicheRne $fiche, CarbonInterface $le): void
    {
        $deLaFiche = [];

        foreach ($fiche->mandats as $mandat) {
            $deLaFiche[$mandat->cle()] ??= $mandat;
        }

        $anciens = CompanyOfficer::query()->where('siren', $siren)->where('dirigeants_source', self::SOURCE)->get();
        $ecrits = [];

        foreach ($deLaFiche as $cle => $mandat) {
            $ligne = self::ligneDuMandat($anciens, $cle, $mandat) ?? new CompanyOfficer;

            self::ecrireMandat($ligne, $siren, $entrepriseId, $mandat, $le);
            $ecrits[] = $ligne->getKey();
        }

        CompanyOfficer::query()
            ->where('siren', $siren)
            ->where('dirigeants_source', self::SOURCE)
            ->where('is_active', true)
            ->whereKeyNot($ecrits)
            ->update(['is_active' => false, 'removal_date' => $le->toDateString(), 'dirigeants_maj_le' => $le]);

        if ($deLaFiche !== []) {
            CompanyOfficer::query()
                ->where('siren', $siren)
                ->where('is_active', true)
                ->whereIn('source', self::SOURCES_REMPLACEES)
                ->update(['is_active' => false, 'removal_date' => $le->toDateString(), 'dirigeants_maj_le' => $le]);
        }
    }

    /**
     * Le mandat de la fiche, reconnu parmi les lignes `rne` du SIREN : la ligne active de même clé ;
     * à défaut, une ligne fermée de même clé et de même date d'effet (le même mandat qui reparaît).
     * Un mandat fermé dont la date diffère est un autre mandat de la même personne : l'historique le garde.
     *
     * @param  Collection<int, CompanyOfficer>  $anciens
     */
    private static function ligneDuMandat(Collection $anciens, string $cle, Mandat $mandat): ?CompanyOfficer
    {
        $memeCle = $anciens->filter(fn (CompanyOfficer $ligne): bool => Mandat::cleDe($ligne->personne_cle, $ligne->role_code, $ligne->role) === $cle);

        return $memeCle->first(fn (CompanyOfficer $ligne): bool => $ligne->is_active)
            ?? $memeCle->first(fn (CompanyOfficer $ligne): bool => $ligne->appointment_date?->toDateString() === $mandat->dateEffet);
    }

    private static function ecrireMandat(CompanyOfficer $ligne, string $siren, ?int $entrepriseId, Mandat $mandat, CarbonInterface $le): void
    {
        $ligne->fill([
            'siren' => $siren,
            'company_id' => $entrepriseId ?? $ligne->company_id,
            'name' => $mandat->nom,
            'personne_cle' => $mandat->personneCle,
            'role_code' => $mandat->codeRole,
            'role' => $mandat->role,
            'role_type' => $mandat->typeRole,
            'type' => $mandat->type,
            'appointment_date' => $mandat->dateEffet,
            'removal_date' => null,
            'birth_date' => $mandat->naissance,
            'is_active' => true,
            'source' => self::SOURCE,
            'dirigeants_source' => self::SOURCE,
            'dirigeants_maj_le' => $le,
        ])->save();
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
