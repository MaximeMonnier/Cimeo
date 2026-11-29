<?php

namespace App\Domaines\Effectifs\Ecriture;

use App\Domaines\Commun\Provenance\Historique;
use App\Domaines\Commun\Provenance\Provenance;
use App\Domaines\Commun\Regles\PerimetreSuivi;
use App\Models\Company;
use App\Models\HistoriqueTrancheEffectif;
use App\Models\SireneEntreprise;
use App\Support\TrancheEffectif;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Seul code du domaine qui écrit les colonnes d'effectif de `companies` et la table
 * `historique_tranches_effectif` (règle 1 de l'ADR-010). La tranche vient de `sirene_entreprises`,
 * chargée chaque mois (ADR-013) : groupe `effectifs`, source `sirene`, daté du fichier (ADR-015).
 */
final class TranchesEffectif
{
    public const SOURCE = 'sirene';

    /** Colonnes de `companies` que l'écriture lit : une ligne reçue entière, comme l'exige `Provenance`. */
    public const COLONNES_ENTREPRISE = ['id', 'siren', 'tranche_effectif', 'annee_effectif', 'effectifs', 'effectifs_source', 'effectifs_maj_le'];

    /**
     * Écrit la tranche de chaque entreprise du lot qui est dans `companies`, retirée comprise ;
     * une unité du stock qui n'y est pas n'écrit rien. Pour un SIREN du périmètre suivi, l'historique
     * n'est touché que pour une tranche absente ou changée.
     *
     * @param  Collection<int, SireneEntreprise>  $unites  lues avec `siren`, `tranche_effectif` et `annee_effectif`
     * @param  CarbonInterface  $le  date du fichier
     * @return int le nombre d'entreprises écrites
     */
    public static function ecrire(Collection $unites, CarbonInterface $le): int
    {
        $sirens = $unites->pluck('siren')->map(strval(...))->all();
        $entreprises = Company::withTrashed()->select(self::COLONNES_ENTREPRISE)->whereIn('siren', $sirens)->get()->keyBy('siren');
        $suivis = array_flip(PerimetreSuivi::parmi($sirens));
        $ouvertes = HistoriqueTrancheEffectif::query()
            ->whereIn('siren', array_map(strval(...), array_keys($suivis)))
            ->whereNull('fin_le')
            ->get()
            ->keyBy('siren');
        $ecrites = 0;

        foreach ($unites as $unite) {
            $siren = (string) $unite->siren;
            $tranche = self::tranche($unite->tranche_effectif);
            $annee = $unite->annee_effectif === null ? null : (int) $unite->annee_effectif;
            $entreprise = $entreprises->get($siren);

            if ($entreprise !== null) {
                Provenance::ecrire($entreprise, 'effectifs', [
                    'tranche_effectif' => $tranche,
                    'annee_effectif' => $annee,
                    'effectifs' => TrancheEffectif::approxHeadcount($tranche),
                ], self::SOURCE, $le);
                $ecrites++;
            }

            if (isset($suivis[$siren]) && self::aChange($ouvertes->get($siren), $tranche, $annee)) {
                Historique::changer(
                    HistoriqueTrancheEffectif::class,
                    ['siren' => $siren],
                    ['tranche_effectif' => $tranche, 'annee_effectif' => $annee],
                    self::SOURCE,
                    $le,
                );
            }
        }

        return $ecrites;
    }

    /** Une tranche vide de SIRENE est une tranche inconnue : `null`, jamais `''`. */
    private static function tranche(mixed $valeur): ?string
    {
        $tranche = is_string($valeur) ? trim($valeur) : '';

        return $tranche === '' ? null : $tranche;
    }

    private static function aChange(?HistoriqueTrancheEffectif $ouverte, ?string $tranche, ?int $annee): bool
    {
        return $ouverte === null
            || $ouverte->tranche_effectif !== $tranche
            || $ouverte->annee_effectif !== $annee;
    }
}
