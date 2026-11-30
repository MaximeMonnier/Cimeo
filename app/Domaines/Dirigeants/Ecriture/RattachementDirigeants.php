<?php

namespace App\Domaines\Dirigeants\Ecriture;

use App\Domaines\Commun\Provenance\Provenance;
use App\Models\Company;
use App\Models\CompanyOfficer;
use App\Models\RneEntreprise;
use Illuminate\Support\Facades\DB;

/**
 * Rend à l'entreprise d'un SIREN les dirigeants et le capital écrits avant qu'elle existe
 * (règle 1 de l'ADR-010, ADR-015) : `company_id` s'écrit ici, dans le domaine qui possède la colonne.
 */
final class RattachementDirigeants
{
    /**
     * @return int le nombre de mandats rattachés
     */
    public static function mandats(string $siren, int $entrepriseId): int
    {
        return CompanyOfficer::query()->where('siren', $siren)->whereNull('company_id')->update(['company_id' => $entrepriseId]);
    }

    /**
     * Rattache la ligne du RNE et recopie son capital sur l'entreprise, daté de la lecture de la
     * fiche (`rne_maj_le`) : `companies.capital` a le RNE pour source (ADR-015, « Capital et
     * opposition »). Une lecture de l'entreprise plus récente que celle de la ligne est gardée.
     *
     * Les lignes et les entreprises du lot se lisent en deux requêtes ; seules les écritures restent
     * une par ligne (`Provenance::ecrire()` enregistre l'entreprise qu'il date).
     *
     * @param  array<int|string, int>  $entreprises  id de l'entreprise, par SIREN valide (`Rattachement::correspondances()`, clé relue par `(string)`)
     * @return int le nombre de lignes rattachées (`siren` est unique : une au plus par SIREN)
     */
    public static function capitaux(array $entreprises): int
    {
        if ($entreprises === []) {
            return 0;
        }

        $parSiren = [];

        foreach ($entreprises as $siren => $entrepriseId) {
            $parSiren[(string) $siren] = $entrepriseId;
        }

        return DB::transaction(function () use ($parSiren): int {
            $lignes = RneEntreprise::query()->whereIn('siren', array_keys($parSiren))->whereNull('company_id')->get();
            $societes = Company::withTrashed()->whereKey(array_values($parSiren))->get()->keyBy('id');
            $rattachees = 0;

            foreach ($lignes as $ligne) {
                $entreprise = $societes->get($parSiren[$ligne->siren]);

                if ($entreprise === null) {
                    continue;
                }

                $ligne->company_id = $entreprise->id;
                $ligne->save();
                $rattachees++;

                $lueLe = $ligne->rne_maj_le;

                if ($lueLe !== null && ($entreprise->rne_maj_le === null || $entreprise->rne_maj_le->lessThan($lueLe))) {
                    Provenance::ecrire($entreprise, 'rne', ['capital' => $ligne->capital], EcritureDirigeants::SOURCE, $lueLe);
                }
            }

            return $rattachees;
        });
    }
}
