<?php

namespace App\Domaines\Scores\Ecriture;

use App\Domaines\Commun\Regles\Empreinte;
use App\Domaines\Scores\Regles\Reprise\Difficultes;
use App\Domaines\Scores\Regles\Reprise\EntrepriseReprise;
use App\Domaines\Scores\Regles\ScoreReprise;
use App\Models\Company;
use App\Models\FinancialData;
use App\Models\OpportunityScore;
use App\Services\NafService;
use App\Support\CacheKeys;
use App\Support\NiveauOpportunite;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Seul code du domaine qui écrit `opportunity_scores` (règle 1 de l'ADR-010, ADR-016 ; l'ancien calcul l'écrit encore
 * jusqu'à la bascule, #576) : une ligne par cible (`companies.is_target`), notée par `ScoreReprise`.
 *
 * Une ligne ne se réécrit que si l'empreinte de ce qu'on y écrirait a changé : elle porte la version du barème et les
 * mois écoulés depuis le dernier événement de la procédure, donc le temps seul suffit à la faire changer (D6). La date
 * du calcul n'entre pas dans l'empreinte : elle ne dit que quand on a écrit. Le score d'une entreprise qui n'est plus
 * cible est retiré. Les comptes se cherchent par SIREN (ADR-015), non par `company_id` comme l'ancien calcul.
 */
final class ScoresReprise
{
    /**
     * Calcule et écrit les scores d'un lot d'entreprises, lus au jour `$au` ; une entreprise qui n'est pas cible n'a pas
     * de score, `retirerLesSorties()` retire le sien.
     *
     * @param  list<int>  $idsEntreprises
     * @return int lignes écrites (nouvelles ou changées)
     */
    public static function calculer(array $idsEntreprises, CarbonImmutable $au): int
    {
        $entreprises = Company::query()
            ->whereKey($idsEntreprises)
            ->where('is_target', true)
            ->select(['id', 'siren', 'naf_code', 'health_status', 'tranche_effectif', 'procedure_date'])
            ->with(['procedureTimeline:id,company_id,event_date', 'difficultyReasons:id,company_id,reason'])
            ->get();

        $sirensAvecComptes = array_flip(FinancialData::query()->whereIn('siren', array_map('strval', $entreprises->pluck('siren')->all()))->distinct()->pluck('siren')->all());
        $naf = resolve(NafService::class);
        $lignes = [];

        foreach ($entreprises as $entreprise) {
            $evenements = $entreprise->procedureTimeline->pluck('event_date')->filter();
            $raisons = $entreprise->difficultyReasons->pluck('reason');
            $lu = new EntrepriseReprise(
                codeNaf: $entreprise->naf_code,
                sante: $entreprise->health_status,
                tranche: $entreprise->tranche_effectif,
                dernierEvenement: $evenements->sortDesc()->first() ?? $entreprise->procedure_date,
                timeline: $entreprise->procedureTimeline->isNotEmpty(),
                raisons: $raisons->count(),
                raisonsGraves: $raisons->intersect(Difficultes::RAISONS_GRAVES)->count(),
                aDesComptes: isset($sirensAvecComptes[$entreprise->siren]),
            );
            $note = ScoreReprise::noter($lu, $au, $naf);
            $detail = Vendeurs::detailEnJson($note->criteres);

            $lignes[$entreprise->id] = [
                'company_id' => $entreprise->id,
                'score' => $note->score,
                'level' => $note->niveau,
                'confidence' => $note->confiance,
                'criteria_details' => $detail,
                'recommendation' => $note->recommandation,
                'empreinte' => Empreinte::de([
                    ScoreReprise::VERSION, $lu->codeNaf, $lu->sante, $lu->tranche, $lu->dernierEvenement?->toDateString(),
                    ScoreReprise::moisDepuisLEvenement($lu, $au), $lu->timeline, $lu->raisons, $lu->raisonsGraves, $lu->aDesComptes,
                    $detail, $note->recommandation,
                ]),
            ];
        }

        $aEcrire = Empreintes::aRecalculer(
            OpportunityScore::query(),
            'company_id',
            array_map(fn (array $ligne): string => $ligne['empreinte'], $lignes),
        );

        if ($aEcrire === []) {
            return 0;
        }

        $maintenant = Date::now();
        $ecrites = array_map(
            fn (array $ligne): array => $ligne + ['calculated_at' => $maintenant],
            array_values(array_intersect_key($lignes, array_flip($aEcrire))),
        );

        DB::transaction(function () use ($ecrites): void {
            // `created_at` est posé à la création seulement : il n'est pas dans les colonnes mises à jour (R54).
            OpportunityScore::query()->upsert($ecrites, ['company_id'], array_keys(array_diff_key($ecrites[0], ['company_id' => 0])));
        });

        self::perimerLesCaches();

        return count($ecrites);
    }

    /**
     * Retire les scores dont l'entreprise n'est plus cible, ou n'existe plus.
     *
     * @param  Collection<int, OpportunityScore>  $lignes  un lot de lignes lues par clé, `id` et `company_id` au moins
     * @return int lignes retirées
     */
    public static function retirerLesSorties(Collection $lignes): int
    {
        $cibles = Company::query()->whereIn('id', $lignes->pluck('company_id')->all())->where('is_target', true)->pluck('id')->all();

        $retirees = Empreintes::retirer($lignes, 'company_id', array_map('strval', $cibles));

        if ($retirees > 0) {
            self::perimerLesCaches();
        }

        return $retirees;
    }

    /**
     * Réécrit `level` depuis `score` pour un lot de lignes, quand les bornes de `NiveauOpportunite` ont bougé : le niveau est
     * dérivé du score mais stocké. Seul `level` est écrit : ni `calculated_at`, ni l'empreinte, ni la recommandation.
     *
     * @param  list<int>  $ids  clés de `opportunity_scores`
     * @return int lignes dont le niveau a changé
     */
    public static function reclasserLesNiveaux(array $ids): int
    {
        // Eloquent n'exprime pas un `CASE` sur une colonne : la même règle que `NiveauOpportunite::fromScore()`, générée
        // depuis les mêmes bornes (test de parité). Le niveau comme le score ne sont jamais nuls.
        $niveau = NiveauOpportunite::sqlCase('score');
        $reclasses = OpportunityScore::query()
            ->whereKey($ids)
            ->whereRaw("level <> ({$niveau})")
            ->update(['level' => DB::raw($niveau)]);

        if ($reclasses > 0) {
            self::perimerLesCaches();
        }

        return $reclasses;
    }

    /**
     * Les écrans lisent des agrégats de scores mis en cache : une écriture les périme.
     */
    private static function perimerLesCaches(): void
    {
        CacheKeys::changerGenerationScores();
        Cache::deleteMultiple(CacheKeys::ALL_SCORE_DEPENDENT);
    }
}
