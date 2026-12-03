import DepartementMapCessions, {
    type CarteData,
} from '@/components/module-cessions/DepartementMapCessions';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { familleAxisTick, familleLabel } from '@/utils/nafUtils';
import { router } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowDown,
    ArrowUp,
    BarChart2,
    Building2,
    GitMerge,
    Info,
    Layers,
    TrendingUp,
} from 'lucide-react';
import { useState } from 'react';
import {
    Bar,
    BarChart,
    CartesianGrid,
    Cell,
    Tooltip as RechartsTooltip,
    ResponsiveContainer,
    XAxis,
    YAxis,
} from 'recharts';

// Types

interface TopSecteur {
    famille: string;
    count: number;
    pct: number;
}

interface ValeurSecteur {
    famille: string;
    valeur_min: number;
    valeur_median: number;
    valeur_max: number;
    nb_entreprises: number;
}

interface SyntheseStats {
    year: number;
    cessions_total: number;
    cessions_prev_year: number;
    procedures_total: number;
    procedures_prev_year: number;
    intersection_count: number;
    valeur_marche_min: number;
    valeur_marche_median: number;
    valeur_marche_max: number;
    nb_valorisees: number;
    taux_couverture: number;
    volume_reel: number;
    volume_reel_nb: number;
    prix_moyen_reel: number;
    tranches_prix: {
        inf_100k: number;
        '100k_500k': number;
        '500k_2m': number;
        sup_2m: number;
    };
    disclaimer: string;
    valeur_par_secteur: ValeurSecteur[];
    top_secteurs: TopSecteur[];
    evolution_cessions: number | null;
    evolution_procedures: number | null;
}

// Helpers

const AVAILABLE_YEARS = [2025, 2024];

const SECTEUR_COLORS = [
    '#3b82f6',
    '#10b981',
    '#f59e0b',
    '#ef4444',
    '#8b5cf6',
    '#06b6d4',
    '#f97316',
    '#84cc16',
    '#ec4899',
    '#6b7280',
];

/** Formate un montant en M€ ou K€ */
function formatValeur(val: number): string {
    if (val === 0) return '–';
    if (val >= 1_000_000) return `${(val / 1_000_000).toFixed(1)} M€`;
    if (val >= 1_000) return `${(val / 1_000).toFixed(0)} K€`;
    return `${val.toFixed(0)} €`;
}

// Composant — Sélecteur d'année

function YearSelector({
    selected,
    onChange,
}: {
    selected: number;
    onChange: (y: number) => void;
}) {
    return (
        <div className="flex items-center gap-1 rounded-lg border bg-muted p-1">
            {AVAILABLE_YEARS.map((y) => (
                <button
                    key={y}
                    onClick={() => onChange(y)}
                    className={`rounded-md px-4 py-1.5 text-sm font-medium transition-colors ${
                        selected === y
                            ? 'bg-background text-foreground shadow-sm'
                            : 'text-muted-foreground hover:text-foreground'
                    }`}
                >
                    {y}
                </button>
            ))}
        </div>
    );
}

// Composant — Badge évolution

function EvolutionBadge({ value }: { value: number | null }) {
    if (value === null) return null;
    const isPositive = value >= 0;
    return (
        <span
            className={`inline-flex items-center gap-0.5 rounded-full px-2 py-0.5 text-xs font-medium ${
                isPositive
                    ? 'bg-green-100 text-green-700'
                    : 'bg-red-100 text-red-700'
            }`}
        >
            {isPositive ? (
                <ArrowUp className="h-3 w-3" />
            ) : (
                <ArrowDown className="h-3 w-3" />
            )}
            {Math.abs(value)}% vs{' '}
            {AVAILABLE_YEARS[AVAILABLE_YEARS.length - 1] - 1}
        </span>
    );
}

// Composant — Graphique top secteurs

function TopSecteursChart({ data }: { data: TopSecteur[] }) {
    const tooltipStyle = {
        backgroundColor: 'hsl(var(--card))',
        border: '1px solid hsl(var(--border))',
        borderRadius: '6px',
        fontSize: '12px',
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    <BarChart2 className="h-5 w-5" />
                    Top secteurs par volume de cessions
                </CardTitle>
                <p className="text-sm text-muted-foreground">
                    Répartition des cessions de fonds BODACC par famille NAF
                </p>
            </CardHeader>
            <CardContent>
                <ResponsiveContainer width="100%" height={320}>
                    <BarChart
                        data={data}
                        layout="vertical"
                        margin={{ top: 5, right: 40, left: 160, bottom: 5 }}
                    >
                        <CartesianGrid
                            strokeDasharray="3 3"
                            horizontal={false}
                        />
                        <XAxis
                            type="number"
                            style={{ fontSize: '11px' }}
                            tickLine={false}
                            axisLine={false}
                            allowDecimals={false}
                        />
                        <YAxis
                            type="category"
                            dataKey="famille"
                            width={155}
                            style={{ fontSize: '11px' }}
                            tickLine={false}
                            axisLine={false}
                            // `dataKey` porte le SLUG — sans ce formateur l'axe affiche « autres_non_classe ».
                            tickFormatter={familleAxisTick}
                        />
                        <RechartsTooltip
                            contentStyle={tooltipStyle}
                            // Le TITRE de l'infobulle est la valeur de l'axe catégoriel, donc le slug.
                            labelFormatter={familleLabel}
                            formatter={(value: number, _: string, entry) => [
                                `${value.toLocaleString('fr-FR')} cessions (${entry.payload.pct}%)`,
                                'Volume',
                            ]}
                        />
                        <Bar dataKey="count" radius={[0, 4, 4, 0]}>
                            {data.map((_, idx) => (
                                <Cell
                                    key={idx}
                                    fill={
                                        SECTEUR_COLORS[
                                            idx % SECTEUR_COLORS.length
                                        ]
                                    }
                                />
                            ))}
                        </Bar>
                    </BarChart>
                </ResponsiveContainer>
            </CardContent>
        </Card>
    );
}

// Composant — Section valeur estimée du marché

const VALEUR_SECTEUR_COLORS = [
    '#3b82f6',
    '#10b981',
    '#f59e0b',
    '#ef4444',
    '#8b5cf6',
];

function ValeurMarcheSection({ stats }: { stats: SyntheseStats }) {
    const tooltipStyle = {
        backgroundColor: 'hsl(var(--card))',
        border: '1px solid hsl(var(--border))',
        borderRadius: '6px',
        fontSize: '12px',
    };

    const hasData = stats.valeur_marche_median > 0;

    return (
        <Card className="border-orange-200">
            <CardHeader className="pb-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <CardTitle className="flex items-center gap-2">
                            <BarChart2 className="h-5 w-5 text-orange-500" />
                            Valeur estimée du marché
                        </CardTitle>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Somme des valorisations médianes des entreprises en
                            intersection cessions × procédures
                        </p>
                    </div>
                    <TooltipProvider>
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <span className="inline-flex cursor-help items-center gap-1.5 rounded-full border border-orange-300 bg-orange-100 px-3 py-1 text-xs font-semibold text-orange-700">
                                    <AlertCircle className="h-3.5 w-3.5" />
                                    Estimation — {stats.taux_couverture ?? 0}%
                                    couverture
                                </span>
                            </TooltipTrigger>
                            <TooltipContent
                                side="bottom"
                                className="max-w-xs text-xs"
                            >
                                Cette estimation est basée sur les entreprises
                                ayant une valorisation calculée (
                                {stats.nb_valorisees} sur{' '}
                                {stats.intersection_count} détectées). Le marché
                                réel est supérieur — les cessions amiables non
                                publiées au BODACC ne sont pas incluses.
                            </TooltipContent>
                        </Tooltip>
                    </TooltipProvider>
                </div>
            </CardHeader>
            <CardContent className="space-y-6">
                {/* Fourchette min/médiane/max */}
                {hasData ? (
                    <div className="grid gap-4 sm:grid-cols-3">
                        <div className="rounded-lg border bg-muted/30 p-4 text-center">
                            <p className="mb-1 text-xs font-medium text-muted-foreground">
                                Estimation basse
                            </p>
                            <p className="text-2xl font-bold text-orange-500 tabular-nums">
                                {formatValeur(stats.valeur_marche_min)}
                            </p>
                        </div>
                        <div className="rounded-lg border-2 border-orange-400 bg-orange-50 p-4 text-center">
                            <p className="mb-1 text-xs font-medium text-orange-700">
                                Estimation médiane
                            </p>
                            <p className="text-3xl font-bold text-orange-600 tabular-nums">
                                {formatValeur(stats.valeur_marche_median)}
                            </p>
                            <p className="mt-1 text-xs text-orange-600">
                                référence
                            </p>
                        </div>
                        <div className="rounded-lg border bg-muted/30 p-4 text-center">
                            <p className="mb-1 text-xs font-medium text-muted-foreground">
                                Estimation haute
                            </p>
                            <p className="text-2xl font-bold text-orange-500 tabular-nums">
                                {formatValeur(stats.valeur_marche_max)}
                            </p>
                        </div>
                    </div>
                ) : (
                    <div className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                        Aucune valorisation disponible pour l'intersection —
                        lancez{' '}
                        <code className="rounded bg-muted px-1 font-mono">
                            php artisan valuation:calculate
                        </code>
                    </div>
                )}

                {/* Volume réel BODACC */}
                {stats.volume_reel > 0 && (
                    <div className="rounded-lg border bg-green-50/50 p-4 dark:bg-green-950/20">
                        <p className="mb-3 text-xs font-semibold tracking-wide text-green-800 uppercase dark:text-green-300">
                            Volume réel déclaré au BODACC
                        </p>
                        <div className="mb-4 grid gap-3 sm:grid-cols-3">
                            <div className="text-center">
                                <p className="text-xs text-muted-foreground">
                                    Volume total
                                </p>
                                <p className="text-2xl font-bold text-green-700 tabular-nums dark:text-green-400">
                                    {formatValeur(stats.volume_reel)}
                                </p>
                            </div>
                            <div className="text-center">
                                <p className="text-xs text-muted-foreground">
                                    Prix moyen
                                </p>
                                <p className="text-xl font-semibold text-green-600 tabular-nums dark:text-green-400">
                                    {formatValeur(stats.prix_moyen_reel)}
                                </p>
                            </div>
                            <div className="text-center">
                                <p className="text-xs text-muted-foreground">
                                    Cessions avec prix
                                </p>
                                <p className="text-xl font-semibold text-green-600 tabular-nums dark:text-green-400">
                                    {stats.volume_reel_nb.toLocaleString(
                                        'fr-FR',
                                    )}
                                </p>
                            </div>
                        </div>
                        {/* Répartition par tranche */}
                        {stats.tranches_prix &&
                            (() => {
                                const t = stats.tranches_prix;
                                const total =
                                    t.inf_100k +
                                    t['100k_500k'] +
                                    t['500k_2m'] +
                                    t.sup_2m;
                                if (total === 0) return null;
                                const pct = (n: number) =>
                                    Math.round((n / total) * 100);
                                const tranches = [
                                    {
                                        label: '< 100k€',
                                        n: t.inf_100k,
                                        color: 'bg-green-300',
                                    },
                                    {
                                        label: '100k–500k€',
                                        n: t['100k_500k'],
                                        color: 'bg-green-400',
                                    },
                                    {
                                        label: '500k–2M€',
                                        n: t['500k_2m'],
                                        color: 'bg-green-500',
                                    },
                                    {
                                        label: '> 2M€',
                                        n: t.sup_2m,
                                        color: 'bg-green-700',
                                    },
                                ];
                                return (
                                    <div>
                                        <p className="mb-1 text-xs text-muted-foreground">
                                            Répartition par tranche
                                        </p>
                                        <div className="mb-2 flex h-3 w-full overflow-hidden rounded-full">
                                            {tranches.map(
                                                (tr) =>
                                                    tr.n > 0 && (
                                                        <div
                                                            key={tr.label}
                                                            className={`${tr.color}`}
                                                            style={{
                                                                width: `${pct(tr.n)}%`,
                                                            }}
                                                            title={`${tr.label}: ${tr.n}`}
                                                        />
                                                    ),
                                            )}
                                        </div>
                                        <div className="flex flex-wrap gap-x-4 gap-y-1">
                                            {tranches.map((tr) => (
                                                <span
                                                    key={tr.label}
                                                    className="text-xs text-muted-foreground"
                                                >
                                                    <span
                                                        className={`mr-1 inline-block h-2 w-2 rounded-sm ${tr.color}`}
                                                    />
                                                    {tr.label}:{' '}
                                                    {tr.n.toLocaleString(
                                                        'fr-FR',
                                                    )}{' '}
                                                    ({pct(tr.n)}%)
                                                </span>
                                            ))}
                                        </div>
                                    </div>
                                );
                            })()}
                        <p className="mt-2 text-xs text-muted-foreground/60">
                            Basé sur les prix publiés au BODACC. ~
                            {Math.round(
                                (stats.volume_reel_nb / stats.cessions_total) *
                                    100,
                            )}
                            % des cessions ont un prix déclaré.
                        </p>
                    </div>
                )}

                {/* Graphique top 5 secteurs par valeur médiane */}
                {(stats.valeur_par_secteur ?? []).length > 0 && (
                    <div>
                        <p className="mb-3 text-sm font-semibold">
                            Top 5 secteurs par valeur médiane estimée
                        </p>
                        <ResponsiveContainer width="100%" height={220}>
                            <BarChart
                                data={stats.valeur_par_secteur}
                                layout="vertical"
                                margin={{
                                    top: 0,
                                    right: 60,
                                    left: 160,
                                    bottom: 0,
                                }}
                            >
                                <CartesianGrid
                                    strokeDasharray="3 3"
                                    horizontal={false}
                                />
                                <XAxis
                                    type="number"
                                    style={{ fontSize: '11px' }}
                                    tickLine={false}
                                    axisLine={false}
                                    tickFormatter={(v: number) =>
                                        formatValeur(v)
                                    }
                                />
                                <YAxis
                                    type="category"
                                    dataKey="famille"
                                    width={155}
                                    style={{ fontSize: '11px' }}
                                    tickLine={false}
                                    axisLine={false}
                                    // `dataKey` porte le SLUG — sans ce formateur l'axe affiche « autres_non_classe ».
                                    tickFormatter={familleAxisTick}
                                />
                                <RechartsTooltip
                                    contentStyle={tooltipStyle}
                                    // Le TITRE de l'infobulle est la valeur de l'axe catégoriel, donc le slug.
                                    labelFormatter={familleLabel}
                                    formatter={(
                                        value: number,
                                        _: string,
                                        entry,
                                    ) => [
                                        `${formatValeur(value)} (${entry.payload.nb_entreprises} entreprises)`,
                                        'Valeur médiane',
                                    ]}
                                />
                                <Bar
                                    dataKey="valeur_median"
                                    radius={[0, 4, 4, 0]}
                                >
                                    {stats.valeur_par_secteur.map((_, idx) => (
                                        <Cell
                                            key={idx}
                                            fill={
                                                VALEUR_SECTEUR_COLORS[
                                                    idx %
                                                        VALEUR_SECTEUR_COLORS.length
                                                ]
                                            }
                                        />
                                    ))}
                                </Bar>
                            </BarChart>
                        </ResponsiveContainer>
                    </div>
                )}

                {/* Disclaimer */}
                <p className="border-t pt-3 text-xs text-muted-foreground italic">
                    {stats.disclaimer}
                </p>
            </CardContent>
        </Card>
    );
}

// Composant — Carte par département

function CarteSection({
    carteData,
    year,
}: {
    carteData: CarteData[];
    year: number;
}) {
    const [selectedDept, setSelectedDept] = useState<string | null>(null);

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    <Layers className="h-5 w-5" />
                    Activité M&A par département
                </CardTitle>
                <p className="text-sm text-muted-foreground">
                    Volume de cessions de fonds détectées par département en{' '}
                    {year}
                </p>
            </CardHeader>
            <CardContent>
                <DepartementMapCessions
                    data={carteData}
                    selectedFamille={null}
                    selectedDept={selectedDept}
                    onSelectDept={setSelectedDept}
                />
            </CardContent>
        </Card>
    );
}

// Composant — Méthodologie

function MethodologieBlock({ stats }: { stats: SyntheseStats }) {
    return (
        <Card className="border-blue-200 bg-blue-50/50">
            <CardHeader>
                <CardTitle className="flex items-center gap-2 text-blue-800">
                    <Info className="h-5 w-5" />
                    Comment ces chiffres sont calculés
                </CardTitle>
            </CardHeader>
            <CardContent className="space-y-4 text-sm text-blue-900">
                <div className="grid gap-4 md:grid-cols-2">
                    <div className="rounded-lg border border-blue-200 bg-white p-4">
                        <div className="mb-2 flex items-center gap-2 font-semibold">
                            <span className="rounded-full bg-green-100 px-2 py-0.5 text-xs text-green-700">
                                Mesuré directement
                            </span>
                            Cessions BODACC
                        </div>
                        <p className="text-xs leading-relaxed text-muted-foreground">
                            Les{' '}
                            <strong>
                                {stats.cessions_total.toLocaleString('fr-FR')}{' '}
                                cessions
                            </strong>{' '}
                            sont issues des annonces officielles BODACC A
                            (Journal officiel des annonces légales), filtrées
                            sur{' '}
                            <code className="rounded bg-muted px-1 text-xs">
                                type_annonce = cession_fonds
                            </code>
                            , hors rectificatifs et annulations.
                        </p>
                    </div>

                    <div className="rounded-lg border border-blue-200 bg-white p-4">
                        <div className="mb-2 flex items-center gap-2 font-semibold">
                            <span className="rounded-full bg-green-100 px-2 py-0.5 text-xs text-green-700">
                                Mesuré directement
                            </span>
                            Procédures collectives
                        </div>
                        <p className="text-xs leading-relaxed text-muted-foreground">
                            Les{' '}
                            <strong>
                                {stats.procedures_total.toLocaleString('fr-FR')}{' '}
                                procédures
                            </strong>{' '}
                            proviennent du scan BODACC (liquidations,
                            redressements, sauvegardes) qualifiées par le moteur
                            de détection de la plateforme (
                            <code className="rounded bg-muted px-1 text-xs">
                                is_target = true
                            </code>
                            ).
                        </p>
                    </div>

                    <div className="rounded-lg border border-orange-200 bg-white p-4">
                        <div className="mb-2 flex items-center gap-2 font-semibold">
                            <span className="rounded-full bg-orange-100 px-2 py-0.5 text-xs text-orange-700">
                                Estimé
                            </span>
                            Reprises judiciaires
                        </div>
                        <p className="text-xs leading-relaxed text-muted-foreground">
                            L'
                            <strong>
                                intersection ({stats.intersection_count}{' '}
                                entreprises)
                            </strong>{' '}
                            est calculée en croisant les SIREN des cessions
                            BODACC avec ceux des entreprises en procédure
                            collective. Il s'agit d'une estimation : toutes ces
                            correspondances ne sont pas nécessairement des
                            reprises judiciaires formalisées.
                        </p>
                    </div>

                    <div className="rounded-lg border border-orange-200 bg-white p-4">
                        <div className="mb-2 flex items-center gap-2 font-semibold">
                            <span className="rounded-full bg-orange-100 px-2 py-0.5 text-xs text-orange-700">
                                Estimé
                            </span>
                            Valeur de marché
                        </div>
                        <p className="text-xs leading-relaxed text-muted-foreground">
                            La valeur de marché est la somme des valorisations
                            médianes des{' '}
                            <strong>{stats.nb_valorisees} entreprises</strong>{' '}
                            de l'intersection disposant d'une valorisation
                            calculée. Elle repose sur le modèle de valorisation
                            interne (multiples effectifs / CA / patrimonial) et
                            constitue une estimation indicative, non une valeur
                            de transaction.
                        </p>
                    </div>
                </div>

                <div className="flex items-start gap-2 rounded-lg border border-blue-200 bg-white p-3 text-xs text-muted-foreground">
                    <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-blue-400" />
                    <span>
                        Les secteurs sont dérivés du code NAF BODACC via un
                        regroupement par famille. La carte représente le volume
                        de cessions par département de siège social. Sources :
                        BODACC (DILA), SIRENE (INSEE), modèle de valorisation
                        Cimeo.
                    </span>
                </div>
            </CardContent>
        </Card>
    );
}

// Types — Props Inertia

interface AcquereurVolume {
    siren_acheteur: string;
    nom_acheteur: string | null;
    nb_acquisitions: number;
    volume_total: number;
    prix_moyen: number;
}

interface PageProps {
    stats: SyntheseStats;
    carte: CarteData[];
    acquereurs: AcquereurVolume[];
    year: number;
}

// Page principale

export default function SyntheseMarche({
    stats,
    carte,
    acquereurs,
    year: initialYear,
}: PageProps) {
    const [selectedYear, setSelectedYear] = useState<number>(initialYear);

    function handleYearChange(year: number) {
        setSelectedYear(year);
        router.visit('/module-cessions/synthese', {
            data: { year },
            only: ['stats', 'carte', 'acquereurs', 'year'],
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
                        <h1 className="mb-1 text-3xl font-bold">
                            Synthèse Marché {selectedYear}
                        </h1>
                        <p className="text-muted-foreground">
                            Volume de cessions, procédures collectives et
                            estimation de la valeur du marché M&A
                        </p>
                    </div>
                    <YearSelector
                        selected={selectedYear}
                        onChange={handleYearChange}
                    />
                </div>

                {/* ── Row 1 — KPI cards ── */}
                <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                    <div className="rounded-lg border bg-card p-6 shadow-sm">
                        <div className="flex items-center gap-3">
                            <div className="rounded-full bg-blue-500/10 p-3">
                                <TrendingUp className="h-6 w-6 text-blue-500" />
                            </div>
                            <div>
                                <p className="text-sm font-medium text-muted-foreground">
                                    Cessions détectées
                                </p>
                                <p className="text-3xl font-bold text-blue-500">
                                    {stats.cessions_total.toLocaleString(
                                        'fr-FR',
                                    )}
                                </p>
                            </div>
                        </div>
                        {stats.evolution_cessions !== null && (
                            <div className="mt-3">
                                <EvolutionBadge
                                    value={stats.evolution_cessions}
                                />
                                <span className="ml-2 text-xs text-muted-foreground">
                                    vs{' '}
                                    {stats.cessions_prev_year.toLocaleString(
                                        'fr-FR',
                                    )}{' '}
                                    en {selectedYear - 1}
                                </span>
                            </div>
                        )}
                    </div>

                    <div className="rounded-lg border bg-card p-6 shadow-sm">
                        <div className="flex items-center gap-3">
                            <div className="rounded-full bg-orange-500/10 p-3">
                                <Building2 className="h-6 w-6 text-orange-500" />
                            </div>
                            <div>
                                <p className="text-sm font-medium text-muted-foreground">
                                    Procédures collectives
                                </p>
                                <p className="text-3xl font-bold text-orange-500">
                                    {stats.procedures_total.toLocaleString(
                                        'fr-FR',
                                    )}
                                </p>
                            </div>
                        </div>
                        {stats.evolution_procedures !== null && (
                            <div className="mt-3">
                                <EvolutionBadge
                                    value={stats.evolution_procedures}
                                />
                                <span className="ml-2 text-xs text-muted-foreground">
                                    vs{' '}
                                    {stats.procedures_prev_year.toLocaleString(
                                        'fr-FR',
                                    )}{' '}
                                    en {selectedYear - 1}
                                </span>
                            </div>
                        )}
                    </div>

                    <div className="rounded-lg border bg-card p-6 shadow-sm">
                        <div className="flex items-center gap-3">
                            <div className="rounded-full bg-purple-500/10 p-3">
                                <GitMerge className="h-6 w-6 text-purple-500" />
                            </div>
                            <div>
                                <p className="text-sm font-medium text-muted-foreground">
                                    Reprises judiciaires
                                </p>
                                <p className="text-3xl font-bold text-purple-500">
                                    {stats.intersection_count.toLocaleString(
                                        'fr-FR',
                                    )}
                                </p>
                            </div>
                        </div>
                        <p className="mt-2 text-xs text-muted-foreground">
                            entreprises dans les deux modules
                        </p>
                    </div>

                    <div className="rounded-lg border bg-card p-6 shadow-sm">
                        <div className="flex items-center gap-3">
                            <div className="rounded-full bg-orange-500/10 p-3">
                                <BarChart2 className="h-6 w-6 text-orange-500" />
                            </div>
                            <div>
                                <p className="text-sm font-medium text-muted-foreground">
                                    Valeur marché estimée
                                </p>
                                <p className="text-3xl font-bold text-orange-500">
                                    {formatValeur(stats.valeur_marche_median)}
                                </p>
                            </div>
                        </div>
                        <p className="mt-2 text-xs text-muted-foreground">
                            médiane · fourchette{' '}
                            {formatValeur(stats.valeur_marche_min)} –{' '}
                            {formatValeur(stats.valeur_marche_max)}
                        </p>
                        <p className="mt-1 inline-flex items-center gap-1 rounded-full bg-orange-100 px-2 py-0.5 text-xs font-medium text-orange-700">
                            <AlertCircle className="h-3 w-3" />
                            Estimation — {stats.taux_couverture ?? 0}%
                            couverture
                        </p>
                    </div>
                </div>

                {/* ── Row 2 — Valeur de marché ── */}
                <ValeurMarcheSection stats={stats} />

                {/* ── Row 3 — Top secteurs ── */}
                {(stats.top_secteurs ?? []).length > 0 && (
                    <TopSecteursChart data={stats.top_secteurs} />
                )}

                {/* ── Row 4 — Top acquéreurs par volume ── */}
                {acquereurs.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Building2 className="h-5 w-5" />
                                Top acquéreurs par volume déclaré
                            </CardTitle>
                            <p className="text-sm text-muted-foreground">
                                Acheteurs ayant déclaré le plus grand volume de
                                transaction au BODACC en {selectedYear}
                            </p>
                        </CardHeader>
                        <CardContent className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b text-left text-xs text-muted-foreground">
                                        <th className="pr-4 pb-2 font-medium">
                                            #
                                        </th>
                                        <th className="pr-4 pb-2 font-medium">
                                            Acquéreur
                                        </th>
                                        <th className="pr-4 pb-2 text-right font-medium">
                                            Acquisitions
                                        </th>
                                        <th className="pr-4 pb-2 text-right font-medium">
                                            Volume total
                                        </th>
                                        <th className="pb-2 text-right font-medium">
                                            Prix moyen
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {acquereurs.map((a, i) => (
                                        <tr
                                            key={a.siren_acheteur}
                                            className="border-b last:border-0 hover:bg-muted/30"
                                        >
                                            <td className="py-2 pr-4 text-xs text-muted-foreground tabular-nums">
                                                {i + 1}
                                            </td>
                                            <td className="py-2 pr-4">
                                                <div className="flex flex-col gap-0">
                                                    <a
                                                        href={`/entreprise/${a.siren_acheteur}`}
                                                        className="font-medium text-foreground hover:underline"
                                                        onClick={(e) =>
                                                            e.stopPropagation()
                                                        }
                                                    >
                                                        {a.nom_acheteur ??
                                                            a.siren_acheteur}
                                                    </a>
                                                    <span className="font-mono text-[10px] text-muted-foreground">
                                                        {a.siren_acheteur}
                                                    </span>
                                                </div>
                                            </td>
                                            <td className="py-2 pr-4 text-right tabular-nums">
                                                <span className="font-semibold">
                                                    {a.nb_acquisitions.toLocaleString(
                                                        'fr-FR',
                                                    )}
                                                </span>
                                            </td>
                                            <td className="py-2 pr-4 text-right tabular-nums">
                                                <span className="font-bold text-green-700 dark:text-green-400">
                                                    {formatValeur(
                                                        a.volume_total,
                                                    )}
                                                </span>
                                            </td>
                                            <td className="py-2 text-right text-muted-foreground tabular-nums">
                                                {formatValeur(a.prix_moyen)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                            <p className="mt-3 text-xs text-muted-foreground/60">
                                Basé uniquement sur les cessions avec prix
                                déclaré au BODACC.
                            </p>
                        </CardContent>
                    </Card>
                )}

                {/* ── Row 5 — Carte ── */}
                <CarteSection carteData={carte} year={selectedYear} />

                {/* ── Row 6 — Méthodologie ── */}
                <MethodologieBlock stats={stats} />
            </div>
        </AppSidebarLayout>
    );
}
