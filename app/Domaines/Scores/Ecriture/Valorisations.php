<?php

namespace App\Domaines\Scores\Ecriture;

use App\Domaines\Commun\Regles\Empreinte;
use App\Domaines\Scores\Regles\MarqueFragile;
use App\Domaines\Scores\Regles\Signaux\DernierExercice;
use App\Domaines\Scores\Regles\Valorisation\EntrepriseValorisee;
use App\Domaines\Scores\Regles\Valorisation\Valorisation;
use App\Models\Company;
use App\Models\CompanyValuation;
use App\Models\FinancialData;
use App\Models\SireneEntreprise;
use App\Services\NafService;
use App\Support\CacheKeys;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Seul code du domaine qui écrit `company_valuations` (règle 1 de l'ADR-010, ADR-016 ; l'ancien calcul, plus planifié depuis
 * la bascule (#576), sort en #577) : une ligne par SIREN, pour chaque cible et chaque vendeur de la population, valorisés par
 * `Valorisation`. Les comptes se cherchent par SIREN (ADR-015).
 *
 * Une ligne ne se réécrit que si l'empreinte de ce qu'on y écrirait a changé : elle porte la version de la règle, et la
 * base des comptes (récents ou anciens) comme leur coefficient d'âge sont dans la valeur écrite, donc le temps seul suffit
 * à la faire changer. La date du calcul n'entre pas dans l'empreinte : elle ne dit que quand on a écrit. Une valorisation
 * dont l'entreprise n'est plus cible ni vendeur est retirée (R48). Une valorisation déjà là pour la même entreprise
 * (même `company_id`, `siren` vide ou non) est mise à jour, jamais doublée.
 */
final class Valorisations
{
    /**
     * Calcule et écrit les valorisations d'un lot de SIREN, que l'appelant a choisis : cibles ou vendeurs.
     *
     * @param  list<string>  $sirens
     * @return int lignes écrites (nouvelles ou changées)
     */
    public static function calculer(array $sirens, CarbonImmutable $au): int
    {
        $lignes = self::lignes(array_map('strval', $sirens), $au);
        $aEcrire = Empreintes::aRecalculer(
            CompanyValuation::query(),
            'siren',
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
            // `created_at` est posé à la création seulement : il n'est pas dans les colonnes mises à jour (R54). MySQL
            // décide de l'UPDATE par l'index unique réel : `siren`, ou `company_id` pour une ligne ancienne sans SIREN,
            // dont le SIREN est donc réécrit aussi.
            CompanyValuation::query()->upsert($ecrites, ['siren'], array_keys($ecrites[0]));
        });

        CacheKeys::perimerLesScores();

        return count($ecrites);
    }

    /**
     * Calcule et écrit les valorisations des vendeurs d'un lot de candidats : seuls ceux que la règle de population retient
     * à la date `$au` (sociétés de détention exclues) sont valorisés.
     *
     * @param  list<string>  $sirens
     * @return int lignes écrites (nouvelles ou changées)
     */
    public static function calculerVendeurs(array $sirens, CarbonImmutable $au): int
    {
        [$population] = PopulationALaDate::membres($sirens, $au);

        return self::calculer(array_map('strval', array_keys($population)), $au);
    }

    /**
     * Retire les valorisations dont le SIREN n'est plus ni cible ni vendeur à la date `$au` : une ligne sans SIREN, que
     * le calcul des cibles n'a pas reprise, n'est celle d'aucune des deux populations.
     *
     * @param  Collection<int, CompanyValuation>  $lignes  un lot de lignes lues par clé, `id` et `siren` au moins
     * @return int lignes retirées
     */
    public static function retirerLesSorties(Collection $lignes, CarbonImmutable $au): int
    {
        $sirens = $lignes->pluck('siren')->filter()->values()->all();
        $cibles = Company::query()->whereIn('siren', $sirens)->where('is_target', true)->pluck('siren')->all();
        [$population] = PopulationALaDate::membres(array_values(array_diff($sirens, $cibles)), $au);

        $retirees = Empreintes::retirer($lignes, 'siren', [...array_map('strval', $cibles), ...array_map('strval', array_keys($population))]);

        if ($retirees > 0) {
            CacheKeys::perimerLesScores();
        }

        return $retirees;
    }

    /**
     * Une ligne à écrire par SIREN, avec l'empreinte de ce qu'elle porte.
     *
     * @param  list<string>  $sirens
     * @return array<string, array<string, scalar|null>> par SIREN
     */
    private static function lignes(array $sirens, CarbonImmutable $au): array
    {
        $entreprises = Company::query()
            ->whereIn('siren', $sirens)
            ->select(['id', 'siren', 'naf_code', 'health_status', 'tranche_effectif'])
            ->withCount('difficultyReasons')
            ->get()
            ->keyBy('siren');
        $stock = SireneEntreprise::query()->whereIn('siren', $sirens)->get(['siren', 'code_naf', 'tranche_effectif'])->keyBy('siren');
        $exercices = FinancialData::query()->whereIn('siren', $sirens)->get(['id', 'siren', 'fiscal_year_end', 'revenue', 'profit', 'equity'])->groupBy('siren');
        $naf = resolve(NafService::class);
        $lignes = [];

        foreach ($sirens as $siren) {
            $societe = $entreprises->get($siren);
            $unite = $stock->get($siren);
            $exercicesDuSiren = $exercices->get($siren, collect());
            // Une entreprise de `companies` se lit là seule, comme au score reprise ; le stock ne sert qu'à un vendeur
            // sans ligne `companies`, dont la santé est celle que lui donne `Vendeurs` (#604).
            $estimation = Valorisation::estimer(
                new EntrepriseValorisee(
                    codeNaf: Colonnes::texte($societe === null ? $unite?->code_naf : $societe->naf_code),
                    sante: $societe === null ? MarqueFragile::sante(null, null, DernierExercice::avant($exercicesDuSiren, $au)) : $societe->health_status,
                    tranche: $societe === null ? $unite?->tranche_effectif : $societe->tranche_effectif,
                    raisons: (int) $societe?->difficulty_reasons_count,
                    exercices: $exercicesDuSiren,
                ),
                $au,
                $naf,
            );
            $methodes = Colonnes::enJson($estimation->methodes);
            $details = Colonnes::enJson($estimation->details);

            $lignes[$siren] = [
                'siren' => $siren,
                'company_id' => $societe?->id,
                'valuation_min' => $estimation->min,
                'valuation_median' => $estimation->mediane,
                'valuation_max' => $estimation->max,
                'base' => $estimation->base,
                'confidence' => $estimation->confiance,
                'methods_used' => $methodes,
                'explanation' => $estimation->explication,
                'details' => $details,
                'empreinte' => Empreinte::de([
                    Valorisation::VERSION, $societe?->id, $estimation->min, $estimation->mediane, $estimation->max, $estimation->base,
                    $estimation->confiance, $methodes, $estimation->explication, $details,
                ]),
            ];
        }

        return $lignes;
    }
}
