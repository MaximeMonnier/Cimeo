import GeographicMap, {
    type GeographicMapHandle,
} from '@/components/analytics/GeographicMap';
import SectorChart from '@/components/analytics/SectorChart';
import TimelineChart from '@/components/analytics/TimelineChart';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import {
    LEVEL_TEXT_CLASSES,
    getLevelFromScore,
    getLevelLabel,
    getLevelRange,
} from '@/lib/utils';
import { familleColor, familleLabel } from '@/utils/nafUtils';
import { router } from '@inertiajs/react';
import {
    BarChart2,
    CheckCircle2,
    MapPin,
    Sparkles,
    Target,
    TrendingUp,
} from 'lucide-react';
import { useRef, useState } from 'react';

import type {
    AnalyticsStats,
    GeographicDataPoint,
    TimelineDataPoint,
} from '@/types';

interface NafCodeRow {
    code: string;
    label: string;
    famille: string;
    count: number;
    pct: number;
    avg_score: number;
    excellent_cnt: number;
    good_cnt: number;
}

interface AnalyticsProps {
    stats: AnalyticsStats;
    scoreDistribution: Record<string, number>;
    scoreRanges: Record<string, number>;
    confidenceDistribution: Record<string, number>;
    topSectors: Record<
        string,
        { count: number; avg_score: number; label?: string }
    >;
    topRegions: Record<
        string,
        { count: number; avg_score: number; department: string }
    >;
    geographicData: GeographicDataPoint[];
    timelineData: TimelineDataPoint[];
    timeline_months: number;
    topNafCodes: NafCodeRow[];
}

// Mapping complet des 96 départements métropolitains + Corse + DOM-TOM
const departmentNames: Record<string, string> = {
    '01': 'Ain',
    '02': 'Aisne',
    '03': 'Allier',
    '04': 'Alpes-de-Haute-Provence',
    '05': 'Hautes-Alpes',
    '06': 'Alpes-Maritimes',
    '07': 'Ardèche',
    '08': 'Ardennes',
    '09': 'Ariège',
    '10': 'Aube',
    '11': 'Aude',
    '12': 'Aveyron',
    '13': 'Bouches-du-Rhône',
    '14': 'Calvados',
    '15': 'Cantal',
    '16': 'Charente',
    '17': 'Charente-Maritime',
    '18': 'Cher',
    '19': 'Corrèze',
    '20': 'Corse',
    '21': "Côte-d'Or",
    '22': "Côtes-d'Armor",
    '23': 'Creuse',
    '24': 'Dordogne',
    '25': 'Doubs',
    '26': 'Drôme',
    '27': 'Eure',
    '28': 'Eure-et-Loir',
    '29': 'Finistère',
    '30': 'Gard',
    '31': 'Haute-Garonne',
    '32': 'Gers',
    '33': 'Gironde',
    '34': 'Hérault',
    '35': 'Ille-et-Vilaine',
    '36': 'Indre',
    '37': 'Indre-et-Loire',
    '38': 'Isère',
    '39': 'Jura',
    '40': 'Landes',
    '41': 'Loir-et-Cher',
    '42': 'Loire',
    '43': 'Haute-Loire',
    '44': 'Loire-Atlantique',
    '45': 'Loiret',
    '46': 'Lot',
    '47': 'Lot-et-Garonne',
    '48': 'Lozère',
    '49': 'Maine-et-Loire',
    '50': 'Manche',
    '51': 'Marne',
    '52': 'Haute-Marne',
    '53': 'Mayenne',
    '54': 'Meurthe-et-Moselle',
    '55': 'Meuse',
    '56': 'Morbihan',
    '57': 'Moselle',
    '58': 'Nièvre',
    '59': 'Nord',
    '60': 'Oise',
    '61': 'Orne',
    '62': 'Pas-de-Calais',
    '63': 'Puy-de-Dôme',
    '64': 'Pyrénées-Atlantiques',
    '65': 'Hautes-Pyrénées',
    '66': 'Pyrénées-Orientales',
    '67': 'Bas-Rhin',
    '68': 'Haut-Rhin',
    '69': 'Rhône',
    '70': 'Haute-Saône',
    '71': 'Saône-et-Loire',
    '72': 'Sarthe',
    '73': 'Savoie',
    '74': 'Haute-Savoie',
    '75': 'Paris',
    '76': 'Seine-Maritime',
    '77': 'Seine-et-Marne',
    '78': 'Yvelines',
    '79': 'Deux-Sèvres',
    '80': 'Somme',
    '81': 'Tarn',
    '82': 'Tarn-et-Garonne',
    '83': 'Var',
    '84': 'Vaucluse',
    '85': 'Vendée',
    '86': 'Vienne',
    '87': 'Haute-Vienne',
    '88': 'Vosges',
    '89': 'Yonne',
    '90': 'Territoire de Belfort',
    '91': 'Essonne',
    '92': 'Hauts-de-Seine',
    '93': 'Seine-Saint-Denis',
    '94': 'Val-de-Marne',
    '95': "Val-d'Oise",
    '97': 'DOM-TOM',
};

function NafCodesTable({ rows }: { rows: NafCodeRow[] }) {
    const [selectedFamille, setSelectedFamille] = useState<string | null>(null);

    const displayed = selectedFamille
        ? rows.filter((r) => r.famille === selectedFamille)
        : rows;

    const maxCount = Math.max(...displayed.map((r) => r.count), 1);

    return (
        <Card>
            <CardHeader className="pb-2">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <CardTitle className="flex items-center gap-2 text-base">
                        <BarChart2 className="h-5 w-5" />
                        {selectedFamille ? (
                            <>
                                <span
                                    className="inline-block h-2.5 w-2.5 flex-shrink-0 rounded-full"
                                    style={{
                                        background:
                                            familleColor(selectedFamille),
                                    }}
                                />
                                Codes NAF — {familleLabel(selectedFamille)}
                            </>
                        ) : (
                            'Top codes NAF — Reprises M&A'
                        )}
                    </CardTitle>
                    <div className="flex items-center gap-3">
                        {selectedFamille && (
                            <button
                                onClick={() => setSelectedFamille(null)}
                                className="text-xs text-muted-foreground underline hover:text-foreground"
                            >
                                Voir toutes les familles
                            </button>
                        )}
                        <span className="text-xs text-muted-foreground">
                            {selectedFamille
                                ? 'Cliquez sur une famille pour changer le filtre'
                                : 'Cliquez sur une famille pour filtrer'}
                        </span>
                    </div>
                </div>
                <p className="mt-1 text-sm text-muted-foreground">
                    Top {rows.length} codes NAF parmi les entreprises-cibles
                    avec un score M&A calculé
                </p>
            </CardHeader>
            <CardContent className="pt-0">
                {displayed.length === 0 ? (
                    <div className="py-6 text-center text-sm text-muted-foreground">
                        Aucune donnée
                    </div>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b text-left">
                                    <th className="w-24 pb-2 font-medium text-muted-foreground">
                                        Code NAF
                                    </th>
                                    <th className="pb-2 font-medium text-muted-foreground">
                                        Activité
                                    </th>
                                    {!selectedFamille && (
                                        <th className="pb-2 font-medium text-muted-foreground">
                                            Famille
                                        </th>
                                    )}
                                    <th className="pr-4 pb-2 text-right font-medium text-muted-foreground">
                                        Volume
                                    </th>
                                    <th className="pr-4 pb-2 text-right font-medium text-muted-foreground">
                                        Score moy.
                                    </th>
                                    <th className="pb-2 text-right font-medium text-muted-foreground">
                                        % du total
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {displayed.map((row) => {
                                    const color = familleColor(row.famille);
                                    const barWidth = Math.min(
                                        100,
                                        (row.count / maxCount) * 100,
                                    );
                                    const scoreColor =
                                        LEVEL_TEXT_CLASSES[
                                            getLevelFromScore(row.avg_score) ??
                                                'low'
                                        ];
                                    return (
                                        <tr
                                            key={row.code}
                                            className="border-b transition-colors last:border-0 hover:bg-muted/30"
                                        >
                                            <td className="py-2 pr-3">
                                                <code className="rounded bg-muted px-1.5 py-0.5 font-mono text-xs text-foreground">
                                                    {row.code}
                                                </code>
                                            </td>
                                            <td className="max-w-xs py-2 pr-4">
                                                <span className="text-sm">
                                                    {row.label}
                                                </span>
                                            </td>
                                            {!selectedFamille && (
                                                <td className="py-2 pr-4">
                                                    <button
                                                        className="flex items-center gap-1.5 text-xs hover:underline"
                                                        onClick={() =>
                                                            setSelectedFamille(
                                                                row.famille,
                                                            )
                                                        }
                                                    >
                                                        <span
                                                            className="inline-block h-2 w-2 flex-shrink-0 rounded-full"
                                                            style={{
                                                                background:
                                                                    color,
                                                            }}
                                                        />
                                                        {familleLabel(
                                                            row.famille,
                                                        )}
                                                    </button>
                                                </td>
                                            )}
                                            <td className="py-2 pr-4 text-right font-medium tabular-nums">
                                                <div className="flex items-center justify-end gap-2">
                                                    <div className="h-1.5 w-16 overflow-hidden rounded-full bg-muted">
                                                        <div
                                                            className="h-full rounded-full transition-all"
                                                            style={{
                                                                width: `${barWidth}%`,
                                                                background:
                                                                    color,
                                                            }}
                                                        />
                                                    </div>
                                                    {row.count.toLocaleString(
                                                        'fr-FR',
                                                    )}
                                                </div>
                                            </td>
                                            <td className="py-2 pr-4 text-right tabular-nums">
                                                <span
                                                    className={`font-semibold ${scoreColor}`}
                                                >
                                                    {row.avg_score}
                                                </span>
                                                <span className="text-xs text-muted-foreground">
                                                    /100
                                                </span>
                                            </td>
                                            <td className="py-2 text-right">
                                                <span className="text-xs text-muted-foreground tabular-nums">
                                                    {row.pct}%
                                                </span>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}

function Analytics({
    stats,
    scoreDistribution,
    scoreRanges,
    confidenceDistribution,
    topSectors,
    topRegions,
    geographicData,
    timelineData,
    timeline_months,
    topNafCodes,
}: AnalyticsProps) {
    const geoMapRef = useRef<GeographicMapHandle>(null);
    const mapSectionRef = useRef<HTMLDivElement>(null);

    const handleMonthsChange = (months: number) => {
        router.visit(route('analytics'), {
            data: { timeline_months: months },
            only: ['timelineData', 'timeline_months'],
            preserveState: true,
            preserveScroll: true,
        });
    };

    const flyToDept = (dept: string) => {
        mapSectionRef.current?.scrollIntoView({
            behavior: 'smooth',
            block: 'center',
        });
        setTimeout(() => geoMapRef.current?.flyToDepartment(dept), 400);
    };

    return (
        <AppSidebarLayout>
            <div className="space-y-6">
                {/* Header */}
                <div>
                    <h2 className="text-3xl font-bold">Analytics Dashboard</h2>
                    <p className="mt-1 text-muted-foreground">
                        Analyse des reprises et scoring des entreprises cibles
                    </p>
                </div>

                {/* KPI Cards */}
                <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                    {/* Entreprises scorées */}
                    <Card className="relative overflow-hidden border-0 bg-gradient-to-br from-blue-50 to-blue-100/50 dark:from-blue-950/40 dark:to-blue-900/20">
                        <div className="absolute top-0 right-0 h-20 w-20 translate-x-4 -translate-y-4 rounded-full bg-blue-200/40 dark:bg-blue-700/20" />
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium text-blue-800 dark:text-blue-300">
                                Entreprises scorées
                            </CardTitle>
                            <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-blue-500/15">
                                <Target className="h-4 w-4 text-blue-600 dark:text-blue-400" />
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div className="text-3xl font-bold text-blue-900 dark:text-blue-100">
                                {stats.total_scored.toLocaleString('fr-FR')}
                            </div>
                            <div className="mt-1 flex items-center gap-1.5">
                                <div className="h-1.5 flex-1 overflow-hidden rounded-full bg-blue-200 dark:bg-blue-800">
                                    <div
                                        className="h-full rounded-full bg-blue-500"
                                        style={{
                                            width: `${Math.round((stats.total_scored / stats.total_companies) * 100)}%`,
                                        }}
                                    />
                                </div>
                                <span className="text-xs text-blue-600/80 dark:text-blue-400">
                                    {Math.round(
                                        (stats.total_scored /
                                            stats.total_companies) *
                                            100,
                                    )}
                                    % des cibles
                                </span>
                            </div>
                        </CardContent>
                    </Card>

                    {/* Score moyen */}
                    <Card className="relative overflow-hidden border-0 bg-gradient-to-br from-violet-50 to-violet-100/50 dark:from-violet-950/40 dark:to-violet-900/20">
                        <div className="absolute top-0 right-0 h-20 w-20 translate-x-4 -translate-y-4 rounded-full bg-violet-200/40 dark:bg-violet-700/20" />
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium text-violet-800 dark:text-violet-300">
                                Score Moyen
                            </CardTitle>
                            <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-violet-500/15">
                                <TrendingUp className="h-4 w-4 text-violet-600 dark:text-violet-400" />
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div className="flex items-baseline gap-1">
                                <span className="text-3xl font-bold text-violet-900 dark:text-violet-100">
                                    {stats.avg_score}
                                </span>
                                <span className="text-sm font-medium text-violet-400">
                                    /100
                                </span>
                            </div>
                            <div className="mt-1 h-1.5 overflow-hidden rounded-full bg-violet-200 dark:bg-violet-800">
                                <div
                                    className="h-full rounded-full bg-violet-500"
                                    style={{ width: `${stats.avg_score}%` }}
                                />
                            </div>
                        </CardContent>
                    </Card>

                    {/* Reprises excellentes */}
                    <Card className="relative overflow-hidden border-0 bg-gradient-to-br from-emerald-50 to-emerald-100/50 dark:from-emerald-950/40 dark:to-emerald-900/20">
                        <div className="absolute top-0 right-0 h-20 w-20 translate-x-4 -translate-y-4 rounded-full bg-emerald-200/40 dark:bg-emerald-700/20" />
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium text-emerald-800 dark:text-emerald-300">
                                Reprises Excellentes
                            </CardTitle>
                            <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-500/15">
                                <Sparkles className="h-4 w-4 text-emerald-600 dark:text-emerald-400" />
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div className="text-3xl font-bold text-emerald-900 dark:text-emerald-100">
                                {stats.excellent_count.toLocaleString('fr-FR')}
                            </div>
                            <p className="mt-1 text-xs text-emerald-700/70 dark:text-emerald-400">
                                Score ≥ 75 •{' '}
                                <span className="font-medium">
                                    {Math.round(
                                        (stats.excellent_count /
                                            stats.total_scored) *
                                            100,
                                    )}
                                    %
                                </span>{' '}
                                du total
                            </p>
                        </CardContent>
                    </Card>

                    {/* Haute confiance */}
                    <Card className="relative overflow-hidden border-0 bg-gradient-to-br from-amber-50 to-amber-100/50 dark:from-amber-950/40 dark:to-amber-900/20">
                        <div className="absolute top-0 right-0 h-20 w-20 translate-x-4 -translate-y-4 rounded-full bg-amber-200/40 dark:bg-amber-700/20" />
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium text-amber-800 dark:text-amber-300">
                                Confiance Élevée
                            </CardTitle>
                            <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-amber-500/15">
                                <CheckCircle2 className="h-4 w-4 text-amber-600 dark:text-amber-400" />
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div className="text-3xl font-bold text-amber-900 dark:text-amber-100">
                                {stats.high_confidence_count.toLocaleString(
                                    'fr-FR',
                                )}
                            </div>
                            <p className="mt-1 text-xs text-amber-700/70 dark:text-amber-400">
                                {Math.round(
                                    (stats.high_confidence_count /
                                        stats.total_scored) *
                                        100,
                                )}
                                % des scores validés
                            </p>
                        </CardContent>
                    </Card>
                </div>

                {/* Graphique d'évolution temporelle */}
                <TimelineChart
                    data={timelineData}
                    months={timeline_months}
                    onMonthsChange={handleMonthsChange}
                />

                {/* Carte géographique */}
                <div ref={mapSectionRef}>
                    <GeographicMap ref={geoMapRef} data={geographicData} />
                </div>

                {/* Score Distribution */}
                <Card>
                    <CardHeader>
                        <CardTitle>
                            Distribution des Scores par Niveau
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div className="space-y-4">
                            <div>
                                <div className="mb-2 flex items-center justify-between">
                                    <span className="text-sm font-medium">
                                        {getLevelLabel('excellent')} (
                                        {getLevelRange('excellent')})
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        {stats.excellent_count} (
                                        {Math.round(
                                            (stats.excellent_count /
                                                stats.total_scored) *
                                                100,
                                        )}
                                        %)
                                    </span>
                                </div>
                                <div className="h-3 w-full overflow-hidden rounded-full bg-secondary">
                                    <div
                                        className="h-full bg-green-500 transition-all"
                                        style={{
                                            width: `${(stats.excellent_count / stats.total_scored) * 100}%`,
                                        }}
                                    />
                                </div>
                            </div>

                            <div>
                                <div className="mb-2 flex items-center justify-between">
                                    <span className="text-sm font-medium">
                                        {getLevelLabel('good')} (
                                        {getLevelRange('good')})
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        {stats.good_count} (
                                        {Math.round(
                                            (stats.good_count /
                                                stats.total_scored) *
                                                100,
                                        )}
                                        %)
                                    </span>
                                </div>
                                <div className="h-3 w-full overflow-hidden rounded-full bg-secondary">
                                    <div
                                        className="h-full bg-blue-500 transition-all"
                                        style={{
                                            width: `${(stats.good_count / stats.total_scored) * 100}%`,
                                        }}
                                    />
                                </div>
                            </div>

                            <div>
                                <div className="mb-2 flex items-center justify-between">
                                    <span className="text-sm font-medium">
                                        {getLevelLabel('medium')} (
                                        {getLevelRange('medium')})
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        {stats.medium_count} (
                                        {Math.round(
                                            (stats.medium_count /
                                                stats.total_scored) *
                                                100,
                                        )}
                                        %)
                                    </span>
                                </div>
                                <div className="h-3 w-full overflow-hidden rounded-full bg-secondary">
                                    <div
                                        className="h-full bg-yellow-500 transition-all"
                                        style={{
                                            width: `${(stats.medium_count / stats.total_scored) * 100}%`,
                                        }}
                                    />
                                </div>
                            </div>

                            <div>
                                <div className="mb-2 flex items-center justify-between">
                                    <span className="text-sm font-medium">
                                        {getLevelLabel('low')} (
                                        {getLevelRange('low')})
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        {stats.low_count} (
                                        {Math.round(
                                            (stats.low_count /
                                                stats.total_scored) *
                                                100,
                                        )}
                                        %)
                                    </span>
                                </div>
                                <div className="h-3 w-full overflow-hidden rounded-full bg-secondary">
                                    <div
                                        className="h-full bg-red-500 transition-all"
                                        style={{
                                            width: `${(stats.low_count / stats.total_scored) * 100}%`,
                                        }}
                                    />
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                {/* Distribution par Tranches */}
                <Card>
                    <CardHeader>
                        <CardTitle>
                            Distribution par Tranches de Score
                        </CardTitle>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Répartition détaillée des entreprises par tranche de
                            10 points. Plus le score est élevé, plus la reprise
                            est attractive.
                        </p>
                    </CardHeader>
                    <CardContent>
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            {Object.entries(scoreRanges).map(
                                ([range, count]) => (
                                    <div
                                        key={range}
                                        className="flex items-center justify-between rounded-lg border p-3"
                                    >
                                        <div>
                                            <span className="text-sm font-medium">
                                                {range}
                                            </span>
                                            <p className="text-xs text-muted-foreground">
                                                {range.startsWith('90')
                                                    ? 'Exceptionnelles'
                                                    : range.startsWith('80')
                                                      ? 'Excellentes'
                                                      : range.startsWith('70')
                                                        ? 'Très bonnes'
                                                        : range.startsWith('60')
                                                          ? 'Bonnes'
                                                          : range.startsWith(
                                                                  '5',
                                                              )
                                                            ? 'Moyennes'
                                                            : range.startsWith(
                                                                    '4',
                                                                )
                                                              ? 'Risquées'
                                                              : 'Faibles'}
                                            </p>
                                        </div>
                                        <span className="text-lg font-bold">
                                            {count}
                                        </span>
                                    </div>
                                ),
                            )}
                        </div>
                    </CardContent>
                </Card>

                {/* Top Départements */}
                <Card>
                    <CardHeader>
                        <CardTitle>Top Départements</CardTitle>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Départements français avec le plus de reprises
                            qualifiées (score 60+). Basé sur le code postal des
                            entreprises.
                        </p>
                    </CardHeader>
                    <CardContent>
                        <div className="space-y-3">
                            {Object.entries(topRegions).map(([key, data]) => (
                                <button
                                    key={key}
                                    onClick={() => flyToDept(data.department)}
                                    className="group flex w-full cursor-pointer items-center justify-between rounded-lg border p-3 text-left transition-colors hover:border-primary/30 hover:bg-accent"
                                >
                                    <div>
                                        <div className="flex items-center gap-1.5 font-medium">
                                            {data.department} -{' '}
                                            {departmentNames[data.department] ||
                                                'Département'}
                                            <MapPin className="h-3.5 w-3.5 text-muted-foreground opacity-0 transition-opacity group-hover:opacity-100" />
                                        </div>
                                        <div className="text-sm text-muted-foreground">
                                            {data.count} reprises qualifiées
                                            (score 60+)
                                        </div>
                                    </div>
                                    <div className="text-right">
                                        <div className="text-lg font-bold">
                                            {data.avg_score}
                                            <span className="text-xs text-muted-foreground">
                                                /100
                                            </span>
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            score moyen
                                        </div>
                                    </div>
                                </button>
                            ))}
                        </div>
                    </CardContent>
                </Card>

                {/* Graphique par secteur */}
                <SectorChart data={topSectors} />

                {/* Top codes NAF détaillés */}
                <NafCodesTable rows={topNafCodes} />
            </div>
        </AppSidebarLayout>
    );
}

export default Analytics;
