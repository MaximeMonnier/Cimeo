<?php

namespace App\Domaines\Effectifs\Comparaison;

use App\Domaines\Commun\Comparaison\Comparable;
use App\Domaines\Commun\Comparaison\Echantillon;
use App\Domaines\Effectifs\Ecriture\TranchesEffectif;
use App\Models\Company;
use App\Models\SireneEntreprise;
use Illuminate\Support\Facades\Date;

/**
 * Compare, cible par cible, la tranche et l'effectif approché que l'ancien code a écrits (Annuaire,
 * Pappers, DataInfogreffe) à ceux que la tranche du stock SIRENE donnerait (ADR-011, ADR-015).
 * Aucun appel extérieur : le stock est déjà chargé chaque mois. Les écarts attendus sont ceux de
 * #195 : un effectif de DataInfogreffe ou de Pappers là où SIRENE n'en déclare aucun, `0` pour
 * « non renseigné » comme pour « aucun salarié », et une tranche que l'ancien code n'écrit pas.
 */
final class ComparaisonEffectifs implements Comparable
{
    /**
     * Les cibles du stock : une entreprise absente du stock n'écrit rien (ADR-015). Sans appel
     * extérieur, l'échantillon n'a pas de plafond.
     *
     * @return list<int>
     */
    public function cles(int $echantillon): array
    {
        return Echantillon::tirer(
            Company::query()
                ->where('is_target', true)
                ->whereIn('siren', SireneEntreprise::query()->select('siren')),
            $echantillon,
        );
    }

    /**
     * @return array<string, scalar|null>
     */
    public function ancien(int|string $cle): array
    {
        return $this->valeurs(Company::query()->findOrFail($cle));
    }

    /**
     * @return SireneEntreprise|null null : le SIREN n'est plus dans le stock
     */
    public function preparer(int|string $cle): ?SireneEntreprise
    {
        $siren = Company::query()->whereKey($cle)->valueOrFail('siren');

        return SireneEntreprise::query()
            ->select(['id', 'siren', 'tranche_effectif', 'annee_effectif', 'imported_at'])
            ->where('siren', $siren)
            ->first();
    }

    /**
     * @param  SireneEntreprise|null  $prepare
     * @return array<string, scalar|null>
     */
    public function nouveau(int|string $cle, mixed $prepare): array
    {
        if ($prepare !== null) {
            $le = $prepare->imported_at === null ? Date::now() : Date::parse($prepare->imported_at);

            TranchesEffectif::ecrire(collect([$prepare]), $le);
        }

        return $this->ancien($cle);
    }

    /**
     * @return array<string, scalar|null>
     */
    private function valeurs(Company $entreprise): array
    {
        return [
            'tranche_effectif' => $entreprise->tranche_effectif,
            'effectifs' => $entreprise->effectifs,
        ];
    }
}
