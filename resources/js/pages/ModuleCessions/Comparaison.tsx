import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { familleAxisTick, familleLabel } from '@/utils/nafUtils';
import { router } from '@inertiajs/react';
import {
    ArrowLeftRight,
    GitCompareArrows,
    Info,
    LayoutGrid,
} from 'lucide-react';
import {
    Bar,
    BarChart,
    CartesianGrid,
    Legend,
    Line,
    LineChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';

// Types

interface YearKpi {
    year: number;
    total: number;
    altares_ref: number | null;
    ecart_pct: number | null;
    is_partial: boolean;
}

interface KpisData {
    years: Record<number, YearKpi>;
    evolution: number | null;
    year_a: number;
    year_b: number;
    note_partiel: string | null;
}

interface AllYearsKpiRow {
    year: number;
    total: number;
    ref_altares: number | null;
    ecart_pct: number | null;
    is_partial: boolean;
}

interface MensuelRow {
    mois: string;
    [k: string]: number | string;
}

interface SecteurRow {
    famille: string;
    variation: number | null;
    [k: string]: number | string | null;
}

interface ComparaisonPageProps {
    kpis: KpisData | null;
    mensuel_compare: MensuelRow[] | null;
    secteurs_compare: SecteurRow[] | null;
    year_a: number;
    year_b: number;
    available_years: number[];
    view_mode: 'global' | 'compare';
    all_years_kpis: AllYearsKpiRow[];
    all_years_mensuel: MensuelRow[];
}

// Constantes & helpers

const MONTH_LABELS: Record<string, string> = {
    '01': 'Jan',
    '02': 'Fév',
    '03': 'Mar',
    '04': 'Avr',
    '05': 'Mai',
    '06': 'Jun',
    '07': 'Jul',
    '08': 'Aoû',
    '09': 'Sep',
    '10': 'Oct',
    '11': 'Nov',
    '12': 'Déc',
};

const COLOR_A = '#94a3b8';
const COLOR_B = '#3b82f6';

// Palette chronologique (du plus ancien au plus récent)
const YEAR_PALETTE = [
    '#94a3b8',
    '#64748b',
    '#3b82f6',
    '#10b981',
    '#f59e0b',
    '#8b5cf6',
];

function getYearColor(year: number, availableYears: number[]): string {
    const sorted = [...availableYears].sort((a, b) => a - b);
    const idx = sorted.indexOf(year);
    return idx >= 0 ? (YEAR_PALETTE[idx] ?? '#94a3b8') : '#94a3b8';
}

function fmtN(n: number): string {
    return n.toLocaleString('fr-FR');
}

function EvoBadge({ value }: { value: number | null }) {
    if (value === null)
        return <span className="text-xs text-muted-foreground">N/D</span>;
    const sign = value > 0 ? '+' : '';
    const cls =
        value > 0
            ? 'bg-green-100 text-green-800'
            : value < 0
              ? 'bg-red-100 text-red-800'
              : 'bg-gray-100 text-gray-700';
    return (
        <Badge className={`${cls} font-mono text-xs`}>
            {sign}
            {value}%
        </Badge>
    );
}

// Sélecteur d'années

function YearSelect({
    label,
    value,
    exclude,
    options,
    onChange,
}: {
    label: string;
    value: number;
    exclude: number;
    options: number[];
    onChange: (y: number) => void;
}) {
    return (
        <div className="flex items-center gap-2">
            <span className="text-sm whitespace-nowrap text-muted-foreground">
                {label}
            </span>
            <select
                aria-label={label}
                value={value}
                onChange={(e) => onChange(Number(e.target.value))}
                className="rounded-md border border-input bg-background px-2 py-1 text-sm font-medium shadow-sm focus:ring-2 focus:ring-ring focus:outline-none"
            >
                {options
                    .filter((y) => y !== exclude)
                    .map((y) => (
                        <option key={y} value={y}>
                            {y}
                        </option>
                    ))}
            </select>
        </div>
    );
}

// Page

export default function Comparaison({
    kpis,
    mensuel_compare,
    secteurs_compare,
    year_a,
    year_b,
    available_years,
    view_mode,
    all_years_kpis,
    all_years_mensuel,
}: ComparaisonPageProps) {
    const mensuelData = (mensuel_compare ?? []).map((r) => ({
        ...r,
        label: MONTH_LABELS[r.mois] ?? r.mois,
    }));
    const allYearsMensuelData = all_years_mensuel.map((r) => ({
        ...r,
        label: MONTH_LABELS[r.mois] ?? r.mois,
    }));
    const hasDataA = (mensuel_compare ?? []).some(
        (r) => ((r[year_a] as number) ?? 0) > 0,
    );
    const sortedYears = [...available_years].sort((a, b) => a - b);

    function navigate(newYearA: number, newYearB: number) {
        router.visit(route('module-cessions.comparaison'), {
            data: { mode: 'compare', year_a: newYearA, year_b: newYearB },
            only: [
                'kpis',
                'mensuel_compare',
                'secteurs_compare',
                'year_a',
                'year_b',
                'view_mode',
            ],
            preserveState: true,
            preserveScroll: true,
        });
    }

    function setMode(mode: 'global' | 'compare') {
        router.visit(route('module-cessions.comparaison'), {
            data: { mode, year_a, year_b },
            only: ['view_mode'],
            preserveState: true,
            preserveScroll: true,
        });
    }

    return (
        <AppSidebarLayout>
            <div className="space-y-6">
                {/* ── En-tête ── */}
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="mb-1 flex items-center gap-2 text-3xl font-bold">
                            <GitCompareArrows className="h-7 w-7 text-primary" />
                            Comparaison annuelle
                        </h1>
                        <p className="text-muted-foreground">
                            {view_mode === 'global'
                                ? "Vue d'ensemble des cessions BODACC sur toutes les années disponibles."
                                : `Évolution des cessions de fonds BODACC entre ${year_a} et ${year_b}.`}
                        </p>
                    </div>

                    {/* Toggle vue */}
                    <div className="flex items-center gap-1 rounded-lg border bg-muted/30 p-1">
                        <button
                            onClick={() => setMode('global')}
                            className={`flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium transition-colors ${
                                view_mode === 'global'
                                    ? 'bg-background text-foreground shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground'
                            }`}
                        >
                            <LayoutGrid className="h-3.5 w-3.5" />
                            Toutes les années
                        </button>
                        <button
                            onClick={() => setMode('compare')}
                            className={`flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium transition-colors ${
                                view_mode === 'compare'
                                    ? 'bg-background text-foreground shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground'
                            }`}
                        >
                            <ArrowLeftRight className="h-3.5 w-3.5" />
                            Comparer 2 années
                        </button>
                    </div>
                </div>

                {/* ══════════════════════════════════════════════════
                    VUE GLOBALE — toutes les années
                ══════════════════════════════════════════════════ */}
                {view_mode === 'global' && (
                    <>
                        {/* KPI par année */}
                        <div
                            className="grid gap-4"
                            style={{
                                gridTemplateColumns: `repeat(${Math.min(sortedYears.length, 4)}, minmax(0, 1fr))`,
                            }}
                        >
                            {all_years_kpis.map((kpi) => (
                                <Card key={kpi.year}>
                                    <CardHeader className="pb-2">
                                        <p className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                                            Cessions {kpi.year}
                                            {kpi.is_partial && (
                                                <Badge className="bg-amber-100 text-[10px] text-amber-800">
                                                    partiel
                                                </Badge>
                                            )}
                                        </p>
                                    </CardHeader>
                                    <CardContent>
                                        <p
                                            className="text-3xl font-bold tabular-nums"
                                            style={{
                                                color: getYearColor(
                                                    kpi.year,
                                                    available_years,
                                                ),
                                            }}
                                        >
                                            {fmtN(kpi.total)}
                                        </p>
                                        {kpi.ref_altares !== null ? (
                                            <div className="mt-1 space-y-0.5">
                                                <p className="text-xs text-muted-foreground">
                                                    Réf. Altares :{' '}
                                                    {fmtN(kpi.ref_altares)}
                                                </p>
                                                {kpi.ecart_pct !== null && (
                                                    <div className="flex items-center gap-1">
                                                        <EvoBadge
                                                            value={
                                                                kpi.ecart_pct
                                                            }
                                                        />
                                                        <span className="text-xs text-muted-foreground">
                                                            vs. Altares
                                                        </span>
                                                    </div>
                                                )}
                                            </div>
                                        ) : (
                                            <p className="mt-1 text-xs text-muted-foreground italic">
                                                Réf. non disponible
                                            </p>
                                        )}
                                    </CardContent>
                                </Card>
                            ))}
                        </div>

                        {/* Graphique multi-années */}
                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    Évolution mensuelle — toutes les années
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <ResponsiveContainer width="100%" height={300}>
                                    <LineChart data={allYearsMensuelData}>
                                        <CartesianGrid
                                            strokeDasharray="3 3"
                                            stroke="#f0f0f0"
                                        />
                                        <XAxis
                                            dataKey="label"
                                            tick={{ fontSize: 12 }}
                                        />
                                        <YAxis tick={{ fontSize: 12 }} />
                                        <Tooltip
                                            formatter={(
                                                v: number,
                                                n: string,
                                            ) => [fmtN(v), `Cessions ${n}`]}
                                        />
                                        <Legend />
                                        {sortedYears.map((year, i) => (
                                            <Line
                                                key={year}
                                                type="monotone"
                                                dataKey={year}
                                                name={String(year)}
                                                stroke={getYearColor(
                                                    year,
                                                    available_years,
                                                )}
                                                strokeWidth={
                                                    i === sortedYears.length - 1
                                                        ? 2.5
                                                        : 1.5
                                                }
                                                dot={{ r: 2 }}
                                                connectNulls
                                            />
                                        ))}
                                    </LineChart>
                                </ResponsiveContainer>
                            </CardContent>
                        </Card>

                        {/* Tableau de comparaison officielle */}
                        <Card>
                            <CardHeader>
                                <div className="flex items-start justify-between gap-2">
                                    <CardTitle>
                                        Comparaison avec les données officielles
                                    </CardTitle>
                                    <div className="flex items-center gap-1.5 rounded-md border border-blue-200 bg-blue-50 px-2 py-1 text-xs whitespace-nowrap text-blue-700">
                                        <Info className="h-3 w-3 shrink-0" />
                                        Source : Altares — Baromètre Cessions de
                                        Fonds
                                    </div>
                                </div>
                            </CardHeader>
                            <CardContent>
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="border-b text-left text-xs text-muted-foreground">
                                                <th className="py-2 pr-4 font-medium">
                                                    Année
                                                </th>
                                                <th className="py-2 pr-4 text-right font-medium">
                                                    Cimeo (BODACC)
                                                </th>
                                                <th className="py-2 pr-4 text-right font-medium">
                                                    Réf. Altares
                                                </th>
                                                <th className="py-2 text-right font-medium">
                                                    Écart Cimeo / Altares
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {[...all_years_kpis]
                                                .sort((a, b) => b.year - a.year)
                                                .map((kpi) => (
                                                    <tr
                                                        key={kpi.year}
                                                        className="border-b last:border-0 hover:bg-muted/40"
                                                    >
                                                        <td className="py-2 pr-4 font-semibold">
                                                            <span
                                                                style={{
                                                                    color: getYearColor(
                                                                        kpi.year,
                                                                        available_years,
                                                                    ),
                                                                }}
                                                            >
                                                                {kpi.year}
                                                            </span>
                                                            {kpi.is_partial && (
                                                                <Badge className="ml-1.5 bg-amber-100 text-[10px] text-amber-800">
                                                                    partiel
                                                                </Badge>
                                                            )}
                                                        </td>
                                                        <td className="py-2 pr-4 text-right font-semibold tabular-nums">
                                                            {fmtN(kpi.total)}
                                                        </td>
                                                        <td className="py-2 pr-4 text-right text-muted-foreground tabular-nums">
                                                            {kpi.ref_altares !==
                                                            null
                                                                ? fmtN(
                                                                      kpi.ref_altares,
                                                                  )
                                                                : '—'}
                                                        </td>
                                                        <td className="py-2 text-right">
                                                            {kpi.ecart_pct !==
                                                            null ? (
                                                                <EvoBadge
                                                                    value={
                                                                        kpi.ecart_pct
                                                                    }
                                                                />
                                                            ) : (
                                                                <span className="text-xs text-muted-foreground">
                                                                    —
                                                                </span>
                                                            )}
                                                        </td>
                                                    </tr>
                                                ))}
                                        </tbody>
                                    </table>
                                </div>
                                <p className="mt-3 text-xs text-muted-foreground">
                                    Un écart positif signifie que Cimeo recense
                                    plus de cessions qu'Altares (périmètre plus
                                    large). Un écart négatif peut indiquer un
                                    scan incomplet sur l'année. Les références
                                    2022–2023 seront ajoutées dès publication du
                                    rapport Altares correspondant.
                                </p>
                            </CardContent>
                        </Card>
                    </>
                )}

                {/* ══════════════════════════════════════════════════
                    VUE COMPARAISON — paire d'années
                ══════════════════════════════════════════════════ */}
                {view_mode === 'compare' && (
                    <>
                        {/* Sélecteur d'années */}
                        {available_years.length >= 2 && (
                            <div className="flex w-fit flex-wrap items-center gap-3 rounded-lg border bg-muted/30 px-4 py-2">
                                <YearSelect
                                    label="Référence"
                                    value={year_a}
                                    exclude={year_b}
                                    options={available_years}
                                    onChange={(y) => navigate(y, year_b)}
                                />
                                <span className="text-muted-foreground">→</span>
                                <YearSelect
                                    label="Comparaison"
                                    value={year_b}
                                    exclude={year_a}
                                    options={available_years}
                                    onChange={(y) => navigate(year_a, y)}
                                />
                            </div>
                        )}

                        {/* Avertissement année partielle */}
                        {kpis?.note_partiel && (
                            <div className="rounded-md border border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-800">
                                ⚠ {kpis.note_partiel}
                            </div>
                        )}

                        {/* KPIs */}
                        <div className="grid gap-4 sm:grid-cols-3">
                            <Card>
                                <CardHeader className="pb-2">
                                    <p className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                                        Cessions {year_b}
                                        {kpis?.years[year_b]?.is_partial && (
                                            <Badge className="bg-amber-100 text-[10px] text-amber-800">
                                                partiel
                                            </Badge>
                                        )}
                                    </p>
                                </CardHeader>
                                <CardContent>
                                    <p className="text-3xl font-bold text-blue-600 tabular-nums">
                                        {kpis?.years[year_b]
                                            ? fmtN(kpis.years[year_b].total)
                                            : '–'}
                                    </p>
                                    {kpis?.years[year_b]?.altares_ref && (
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            Réf. Altares :{' '}
                                            {fmtN(
                                                kpis.years[year_b].altares_ref!,
                                            )}
                                            {kpis.years[year_b].ecart_pct !==
                                                null && (
                                                <span className="ml-1">
                                                    (
                                                    {
                                                        kpis.years[year_b]
                                                            .ecart_pct
                                                    }
                                                    % d'écart)
                                                </span>
                                            )}
                                        </p>
                                    )}
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader className="pb-2">
                                    <p className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                                        Cessions {year_a}
                                        {kpis?.years[year_a]?.is_partial && (
                                            <Badge className="bg-amber-100 text-[10px] text-amber-800">
                                                partiel
                                            </Badge>
                                        )}
                                    </p>
                                </CardHeader>
                                <CardContent>
                                    <p className="text-3xl font-bold text-slate-500 tabular-nums">
                                        {kpis?.years[year_a]
                                            ? fmtN(kpis.years[year_a].total)
                                            : '–'}
                                    </p>
                                    {kpis?.years[year_a]?.altares_ref && (
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            Réf. Altares :{' '}
                                            {fmtN(
                                                kpis.years[year_a].altares_ref!,
                                            )}
                                        </p>
                                    )}
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader className="pb-2">
                                    <p className="text-sm font-medium text-muted-foreground">
                                        Évolution
                                    </p>
                                </CardHeader>
                                <CardContent>
                                    <div className="text-3xl font-bold">
                                        <EvoBadge
                                            value={kpis?.evolution ?? null}
                                        />
                                    </div>
                                    {kpis?.years[year_a] &&
                                        kpis?.years[year_b] && (
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                Δ{' '}
                                                {kpis.years[year_b].total -
                                                    kpis.years[year_a].total >
                                                0
                                                    ? '+'
                                                    : ''}
                                                {fmtN(
                                                    kpis.years[year_b].total -
                                                        kpis.years[year_a]
                                                            .total,
                                                )}{' '}
                                                cessions
                                            </p>
                                        )}
                                </CardContent>
                            </Card>
                        </div>

                        {/* Évolution mensuelle */}
                        <Card>
                            <CardHeader>
                                <CardTitle>Évolution mensuelle</CardTitle>
                            </CardHeader>
                            <CardContent>
                                {!hasDataA ? (
                                    <div className="flex h-48 items-center justify-center text-center text-sm text-muted-foreground">
                                        Données {year_a} non disponibles.
                                    </div>
                                ) : (
                                    <ResponsiveContainer
                                        width="100%"
                                        height={280}
                                    >
                                        <LineChart data={mensuelData}>
                                            <CartesianGrid
                                                strokeDasharray="3 3"
                                                stroke="#f0f0f0"
                                            />
                                            <XAxis
                                                dataKey="label"
                                                tick={{ fontSize: 12 }}
                                            />
                                            <YAxis tick={{ fontSize: 12 }} />
                                            <Tooltip
                                                formatter={(
                                                    v: number,
                                                    n: string,
                                                ) => [fmtN(v), `Cessions ${n}`]}
                                            />
                                            <Legend />
                                            <Line
                                                type="monotone"
                                                dataKey={year_a}
                                                name={String(year_a)}
                                                stroke={COLOR_A}
                                                strokeWidth={2}
                                                dot={{ r: 3 }}
                                                connectNulls
                                            />
                                            <Line
                                                type="monotone"
                                                dataKey={year_b}
                                                name={String(year_b)}
                                                stroke={COLOR_B}
                                                strokeWidth={2.5}
                                                dot={{ r: 3 }}
                                                connectNulls
                                            />
                                        </LineChart>
                                    </ResponsiveContainer>
                                )}
                            </CardContent>
                        </Card>

                        {/* Comparaison sectorielle */}
                        {(secteurs_compare ?? []).length > 0 && (
                            <Card>
                                <CardHeader>
                                    <CardTitle>Par secteur</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <ResponsiveContainer
                                        width="100%"
                                        height={240}
                                        className="mb-6"
                                    >
                                        <BarChart
                                            data={secteurs_compare ?? []}
                                            layout="vertical"
                                            margin={{
                                                left: 120,
                                                right: 30,
                                                top: 4,
                                                bottom: 4,
                                            }}
                                        >
                                            <CartesianGrid
                                                strokeDasharray="3 3"
                                                horizontal={false}
                                            />
                                            <XAxis
                                                type="number"
                                                tick={{ fontSize: 11 }}
                                            />
                                            <YAxis
                                                type="category"
                                                dataKey="famille"
                                                tick={{ fontSize: 11 }}
                                                width={120}
                                                // `dataKey` porte le SLUG — sans ce formateur l'axe affiche « logiciel_it ».
                                                tickFormatter={familleAxisTick}
                                            />
                                            <Tooltip
                                                formatter={(
                                                    v: number,
                                                    n: string,
                                                ) => [fmtN(v), `Cessions ${n}`]}
                                                // Le TITRE de l'infobulle est la valeur de l'axe catégoriel, donc le slug.
                                                labelFormatter={familleLabel}
                                            />
                                            <Legend />
                                            <Bar
                                                dataKey={year_a}
                                                name={String(year_a)}
                                                fill={COLOR_A}
                                                radius={[0, 2, 2, 0]}
                                            />
                                            <Bar
                                                dataKey={year_b}
                                                name={String(year_b)}
                                                fill={COLOR_B}
                                                radius={[0, 2, 2, 0]}
                                            />
                                        </BarChart>
                                    </ResponsiveContainer>
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-sm">
                                            <thead>
                                                <tr className="border-b text-left text-xs text-muted-foreground">
                                                    <th className="py-2 pr-4 font-medium">
                                                        Secteur
                                                    </th>
                                                    <th
                                                        className="py-2 pr-4 text-right font-medium"
                                                        style={{
                                                            color: COLOR_A,
                                                        }}
                                                    >
                                                        {year_a}
                                                    </th>
                                                    <th
                                                        className="py-2 pr-4 text-right font-medium"
                                                        style={{
                                                            color: COLOR_B,
                                                        }}
                                                    >
                                                        {year_b}
                                                    </th>
                                                    <th className="py-2 text-right font-medium">
                                                        Évolution
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {(secteurs_compare ?? []).map(
                                                    (row) => (
                                                        <tr
                                                            key={row.famille}
                                                            className="border-b last:border-0 hover:bg-muted/40"
                                                        >
                                                            <td className="py-2 pr-4 font-medium">
                                                                {familleLabel(
                                                                    row.famille,
                                                                )}
                                                            </td>
                                                            <td className="py-2 pr-4 text-right text-slate-500 tabular-nums">
                                                                {fmtN(
                                                                    (row[
                                                                        year_a
                                                                    ] as number) ??
                                                                        0,
                                                                )}
                                                            </td>
                                                            <td className="py-2 pr-4 text-right font-semibold text-blue-600 tabular-nums">
                                                                {fmtN(
                                                                    (row[
                                                                        year_b
                                                                    ] as number) ??
                                                                        0,
                                                                )}
                                                            </td>
                                                            <td className="py-2 text-right">
                                                                <EvoBadge
                                                                    value={
                                                                        row.variation
                                                                    }
                                                                />
                                                            </td>
                                                        </tr>
                                                    ),
                                                )}
                                            </tbody>
                                        </table>
                                    </div>
                                </CardContent>
                            </Card>
                        )}
                    </>
                )}
            </div>
        </AppSidebarLayout>
    );
}
