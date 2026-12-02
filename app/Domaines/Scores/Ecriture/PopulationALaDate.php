<?php

namespace App\Domaines\Scores\Ecriture;

use App\Models\Company;
use App\Models\FinancialData;
use App\Models\HistoriqueTrancheEffectif;
use App\Models\SireneEntreprise;
use App\Models\Vente;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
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
     * @return list<Builder<Model>>
     */
    public static function candidats(CarbonImmutable $au): array
    {
        return [
            SireneEntreprise::query()->select(['id', 'siren'])->where(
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
            Company::query()->select(['id', 'siren'])
                ->whereDate('fermee_le', '>', $au)
                ->whereNotIn('siren', SireneEntreprise::query()->select('siren')),
        ];
    }

    /**
     * @param  list<string>  $sirens
     * @return array<string, list<string>> les preuves des ventes publiées dans les 24 mois qui suivent `$au`, par SIREN
     */
    public static function ventesSuivantes(array $sirens, CarbonImmutable $au): array
    {
        return Vente::query()
            ->whereIn('siren', $sirens)
            ->whereDate('vendue_le', '>', $au)
            ->whereDate('vendue_le', '<=', $au->addMonths(self::HORIZON_EN_MOIS))
            ->get(['siren', 'preuve'])
            ->groupBy('siren')
            ->map(fn ($ventes): array => $ventes->pluck('preuve')->unique()->values()->all())
            ->all();
    }
}
