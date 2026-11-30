<?php

namespace App\Domaines\Dirigeants\Ecriture;

use App\Domaines\Dirigeants\Regles\Mandat;
use App\Models\CompanyOfficer;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Met à jour les mandats d'une source pour un SIREN (ADR-015) : un mandat de la liste est créé ou
 * mis à jour, un mandat actif de la source qui n'y figure plus est fermé, jamais supprimé. Une
 * règle écrite une fois, pour le RNE et pour le complément de la Recherche d'entreprises.
 */
final class MandatsDuSiren
{
    /**
     * Les SIREN que le nouveau code couvre : ceux qui ont un mandat du RNE ou du complément. Un
     * mandat de l'ancien code n'a pas de `dirigeants_source`. Sans SIREN vide : un `NOT IN` qui en
     * lit un ne rend aucune ligne.
     *
     * @return Builder<CompanyOfficer>
     */
    public static function sirenCouverts(): Builder
    {
        return CompanyOfficer::query()
            ->select('siren')
            ->whereNotNull('siren')
            ->whereIn('dirigeants_source', [EcritureDirigeants::SOURCE, ComplementDirigeants::SOURCE]);
    }

    /**
     * @param  list<Mandat>  $mandats  tels que la source les liste, doublons compris
     */
    public static function synchroniser(string $siren, ?int $entrepriseId, string $source, array $mandats, CarbonInterface $le): void
    {
        $deLaSource = [];

        foreach ($mandats as $mandat) {
            $deLaSource[$mandat->cle()] ??= $mandat;
        }

        $anciens = CompanyOfficer::query()->where('siren', $siren)->where('dirigeants_source', $source)->get();
        $ecrits = [];

        foreach ($deLaSource as $cle => $mandat) {
            $ligne = self::ligneDuMandat($anciens, $cle, $mandat) ?? new CompanyOfficer;

            self::ecrire($ligne, $siren, $entrepriseId, $source, $mandat, $le);
            $ecrits[] = $ligne->getKey();
        }

        CompanyOfficer::query()
            ->where('siren', $siren)
            ->where('dirigeants_source', $source)
            ->where('is_active', true)
            ->whereKeyNot($ecrits)
            ->update(['is_active' => false, 'removal_date' => $le->toDateString(), 'dirigeants_maj_le' => $le]);
    }

    /**
     * Le mandat de la source, reconnu parmi ses lignes du SIREN : la ligne active de même clé ; à
     * défaut, une ligne fermée de même clé et de même date d'effet (le même mandat qui reparaît).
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

    private static function ecrire(CompanyOfficer $ligne, string $siren, ?int $entrepriseId, string $source, Mandat $mandat, CarbonInterface $le): void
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
            'source' => $source,
            'dirigeants_source' => $source,
            'dirigeants_maj_le' => $le,
        ])->save();
    }
}
