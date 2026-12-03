<?php

namespace App\Domaines\Scores\Ecriture;

use App\Domaines\Commun\Provenance\Provenance;
use App\Domaines\Scores\Regles\MarqueFragile;
use App\Domaines\Scores\Regles\Signaux\DernierExercice;
use App\Models\Company;
use App\Models\FinancialData;
use App\Support\CacheKeys;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;

/**
 * Seul code qui écrit `companies.health_status` (règle 1 de l'ADR-010, ADR-016) : la marque « fragile » de
 * `MarqueFragile`, lue dans l'état de procédure (écrit par les procédures) et le dernier exercice clos à la date du
 * calcul, cherché par SIREN (ADR-015). Groupe de provenance `scores`.
 *
 * La colonne n'a pas d'empreinte : une entreprise n'est réécrite que si la marque change, ou si le domaine ne l'a encore
 * jamais écrite (`scores_source` vide) ; `scores_maj_le` dit quand elle l'a été.
 */
final class Difficultes
{
    public const SOURCE = 'calcul';

    /** Colonnes qu'un lot doit porter pour être marqué. */
    public const COLONNES = ['id', 'siren', 'procedure_etat', 'procedure_type', 'health_status', 'scores_source', 'scores_maj_le'];

    /**
     * @param  Collection<int, Company>  $entreprises  lues avec `COLONNES`
     * @return int entreprises écrites
     */
    public static function marquer(Collection $entreprises, CarbonImmutable $au): int
    {
        $exercices = FinancialData::query()
            ->whereIn('siren', $entreprises->pluck('siren')->filter()->map(fn (mixed $siren): string => (string) $siren)->values()->all())
            ->get(['id', 'siren', 'fiscal_year_end', 'profit', 'equity'])
            ->groupBy('siren');
        $maintenant = Date::now();
        $ecrites = 0;

        foreach ($entreprises as $entreprise) {
            $sante = MarqueFragile::sante(
                $entreprise->procedure_etat,
                $entreprise->procedure_type,
                DernierExercice::avant($exercices->get((string) $entreprise->siren, collect()), $au),
            );

            if ($sante === $entreprise->health_status && $entreprise->scores_source !== null) {
                continue;
            }

            Provenance::ecrire($entreprise, 'scores', ['health_status' => $sante], self::SOURCE, $maintenant);
            $ecrites++;
        }

        if ($ecrites > 0) {
            CacheKeys::perimerLesScores();
        }

        return $ecrites;
    }
}
