<?php

namespace App\Domaines\Scores\Ecriture;

use App\Domaines\Scores\Regles\EntrepriseALaDate;
use App\Domaines\Scores\Regles\PopulationVendeur;
use App\Models\Company;
use App\Models\FinancialData;
use App\Models\HistoriqueTrancheEffectif;
use App\Models\SireneEntreprise;
use App\Models\Vente;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Les entreprises que la mesure examine à une date, et les ventes qui les suivent (ADR-016).
 */
final class PopulationALaDate
{
    /** Horizon de la mesure : les ventes publiées dans les 24 mois qui suivent la date lue. */
    public const HORIZON_EN_MOIS = 24;

    /**
     * Les candidats, en deux lots de lignes lus par clé : les unités du stock SIRENE employeuses aujourd'hui,
     * dotées d'une tranche d'effectif à la date (peut-être employeuses alors, plus aujourd'hui ; l'historique
     * n'est tenu que depuis fin novembre 2026) ou d'un chiffre d'affaires positif connu, puis les entreprises fermées depuis la date, que le stock n'a plus. La règle de
     * population (`PopulationVendeur`) tranche ensuite, à la date. Tranche et chiffre d'affaires se cherchent
     * par `EXISTS` corrélé : un `IN` se relirait en entier à chaque lot.
     *
     * Limite : une entreprise radiée avant aujourd'hui n'est plus au stock et n'est candidate que si `companies`
     * la connaît ; la mesure voit surtout les entreprises qui vivent encore (ADR-016, « Mesure sur le passé »).
     *
     * @return array{stock: Builder<Model>, fermees: Builder<Model>}
     */
    public static function candidats(CarbonImmutable $au): array
    {
        return [
            'stock' => SireneEntreprise::query()->select(['id', 'siren'])->where(
                fn (Builder $stock): Builder => $stock
                    ->where('est_employeur', true)
                    ->orWhereExists(
                        HistoriqueTrancheEffectif::query()
                            ->whereColumn('historique_tranches_effectif.siren', 'sirene_entreprises.siren')
                            ->where('debut_le', '<=', $au->endOfDay())
                            ->where(fn (Builder $ligne): Builder => $ligne->whereNull('fin_le')->orWhere('fin_le', '>', $au->endOfDay())),
                    )
                    ->orWhereExists(
                        FinancialData::query()->whereColumn('financial_data.siren', 'sirene_entreprises.siren')->where('revenue', '>', 0),
                    ),
            ),
            'fermees' => Company::query()->select(['id', 'siren'])
                ->whereDate('fermee_le', '>', $au)
                ->whereNotIn('siren', SireneEntreprise::query()->select('siren')),
        ];
    }

    /**
     * Parcourt les candidats à une date par lots de clés, sans position gardée : pour une lecture qui n'écrit rien.
     *
     * @param  Closure(list<string>): void  $lot  les SIREN d'un lot
     */
    public static function parcourir(CarbonImmutable $au, int $taille, Closure $lot): void
    {
        foreach (self::candidats($au) as $candidats) {
            $candidats->chunkById($taille, function (Collection $lignes) use ($lot): void {
                /** @var Collection<int, Model> $lignes */
                $lot($lignes->pluck('siren')->all());
            });
        }
    }

    /**
     * La population vendeur parmi des candidats : ceux que `PopulationVendeur` retient à la date, lus à cette date, et
     * le nombre d'exclus par motif.
     *
     * @param  list<string>  $sirens
     * @return array{0: array<string, EntrepriseALaDate>, 1: array<string, int>}
     */
    public static function membres(array $sirens, CarbonImmutable $au): array
    {
        $population = [];
        $exclus = [];

        foreach (LectureSignaux::lire($sirens, $au) as $siren => $entreprise) {
            $motif = PopulationVendeur::exclusionDe($entreprise, $au);

            if ($motif === null) {
                $population[$siren] = $entreprise;
            } else {
                $exclus[$motif] = ($exclus[$motif] ?? 0) + 1;
            }
        }

        return [$population, $exclus];
    }

    /**
     * @param  list<string>  $sirens
     * @return array<string, list<string>> les preuves des ventes publiées dans les 24 mois qui suivent `$au`, par SIREN
     */
    public static function ventesSuivantes(array $sirens, CarbonImmutable $au): array
    {
        return Vente::query()
            ->whereIn('siren', array_map('strval', $sirens))
            ->whereDate('vendue_le', '>', $au)
            ->whereDate('vendue_le', '<=', $au->addMonths(self::HORIZON_EN_MOIS))
            ->get(['siren', 'preuve'])
            ->groupBy('siren')
            ->map(fn ($ventes): array => $ventes->pluck('preuve')->unique()->values()->all())
            ->all();
    }
}
