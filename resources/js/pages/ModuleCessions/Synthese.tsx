import { StatsCard } from '@/components/common/StatsCard';
import DepartementMapCessions, { type CarteData } from '@/components/module-cessions/DepartementMapCessions';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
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
import { useCallback, useEffect, useState } from 'react';
import {
    Bar,
    BarChart,
    CartesianGrid,
    Cell,
    ResponsiveContainer,
    Tooltip as RechartsTooltip,
    XAxis,
    YAxis,
} from 'recharts';

// =============================================================================
// Types
// =============================================================================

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
    disclaimer: string;
    valeur_par_secteur: ValeurSecteur[];
    top_secteurs: TopSecteur[];
    evolution_cessions: number | null;
    evolution_procedures: number | null;
}

// =============================================================================
// Helpers
// =============================================================================

const AVAILABLE_YEARS = [2025, 2024];

const SECTEUR_COLORS = [
    '#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6',
    '#06b6d4', '#f97316', '#84cc16', '#ec4899', '#6b7280',
];

/** Formate un montant en M€ ou K€ */
function formatValeur(val: number): string {
    if (val === 0) return '–';
    if (val >= 1_000_000) return `${(val / 1_000_000).toFixed(1)} M€`;
    if (val >= 1_000) return `${(val / 1_000).toFixed(0)} K€`;
    return `${val.toFixed(0)} €`;
}

// =============================================================================
// Composant — Sélecteur d'année
// =============================================================================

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

// =============================================================================
// Composant — Badge évolution
// =============================================================================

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
            {isPositive ? <ArrowUp className="h-3 w-3" /> : <ArrowDown className="h-3 w-3" />}
            {Math.abs(value)}% vs {AVAILABLE_YEARS[AVAILABLE_YEARS.length - 1] - 1}
        </span>
    );
}

// =============================================================================
// Composant — Graphique top secteurs
// =============================================================================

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
                        <CartesianGrid strokeDasharray="3 3" horizontal={false} />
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
                        />
                        <RechartsTooltip
                            contentStyle={tooltipStyle}
                            formatter={(value: number, _: string, entry) => [
                                `${value.toLocaleString('fr-FR')} cessions (${entry.payload.pct}%)`,
                                'Volume',
                            ]}
                        />
                        <Bar dataKey="count" radius={[0, 4, 4, 0]}>
                            {data.map((_, idx) => (
                                <Cell key={idx} fill={SECTEUR_COLORS[idx % SECTEUR_COLORS.length]} />
                            ))}
                        </Bar>
                    </BarChart>
                </ResponsiveContainer>
            </CardContent>
        </Card>
    );
}

// =============================================================================
// Composant — Section valeur estimée du marché
// =============================================================================

const VALEUR_SECTEUR_COLORS = [
    '#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6',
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
                <div className="flex items-start justify-between flex-wrap gap-3">
                    <div>
                        <CardTitle className="flex items-center gap-2">
                            <BarChart2 className="h-5 w-5 text-orange-500" />
                            Valeur estimée du marché
                        </CardTitle>
                        <p className="text-sm text-muted-foreground mt-1">
                            Somme des valorisations médianes des entreprises en intersection cessions × procédures
                        </p>
                    </div>
                    <TooltipProvider>
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <span className="inline-flex cursor-help items-center gap-1.5 rounded-full border border-orange-300 bg-orange-100 px-3 py-1 text-xs font-semibold text-orange-700">
                                    <AlertCircle className="h-3.5 w-3.5" />
                                    Estimation — {stats.taux_couverture ?? 0}% couverture
                                </span>
                            </TooltipTrigger>
                            <TooltipContent side="bottom" className="max-w-xs text-xs">
                                Cette estimation est basée sur les entreprises ayant une valorisation calculée ({stats.nb_valorisees} sur {stats.intersection_count} détectées).
                                Le marché réel est supérieur — les cessions amiables non publiées au BODACC ne sont pas incluses.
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
                            <p className="text-xs font-medium text-muted-foreground mb-1">Estimation basse</p>
                            <p className="text-2xl font-bold text-orange-500 tabular-nums">
                                {formatValeur(stats.valeur_marche_min)}
                            </p>
                        </div>
                        <div className="rounded-lg border-2 border-orange-400 bg-orange-50 p-4 text-center">
                            <p className="text-xs font-medium text-orange-700 mb-1">Estimation médiane</p>
                            <p className="text-3xl font-bold text-orange-600 tabular-nums">
                                {formatValeur(stats.valeur_marche_median)}
                            </p>
                            <p className="text-xs text-orange-600 mt-1">référence</p>
                        </div>
                        <div className="rounded-lg border bg-muted/30 p-4 text-center">
                            <p className="text-xs font-medium text-muted-foreground mb-1">Estimation haute</p>
                            <p className="text-2xl font-bold text-orange-500 tabular-nums">
                                {formatValeur(stats.valeur_marche_max)}
                            </p>
                        </div>
                    </div>
                ) : (
                    <div className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                        Aucune valorisation disponible pour l'intersection — lancez{' '}
                        <code className="rounded bg-muted px-1 font-mono">php artisan valuation:calculate</code>
                    </div>
                )}

                {/* Graphique top 5 secteurs par valeur médiane */}
                {(stats.valeur_par_secteur ?? []).length > 0 && (
                    <div>
                        <p className="text-sm font-semibold mb-3">Top 5 secteurs par valeur médiane estimée</p>
                        <ResponsiveContainer width="100%" height={220}>
                            <BarChart
                                data={stats.valeur_par_secteur}
                                layout="vertical"
                                margin={{ top: 0, right: 60, left: 160, bottom: 0 }}
                            >
                                <CartesianGrid strokeDasharray="3 3" horizontal={false} />
                                <XAxis
                                    type="number"
                                    style={{ fontSize: '11px' }}
                                    tickLine={false}
                                    axisLine={false}
                                    tickFormatter={(v: number) => formatValeur(v)}
                                />
                                <YAxis
                                    type="category"
                                    dataKey="famille"
                                    width={155}
                                    style={{ fontSize: '11px' }}
                                    tickLine={false}
                                    axisLine={false}
                                />
                                <RechartsTooltip
                                    contentStyle={tooltipStyle}
                                    formatter={(value: number, _: string, entry) => [
                                        `${formatValeur(value)} (${entry.payload.nb_entreprises} entreprises)`,
                                        'Valeur médiane',
                                    ]}
                                />
                                <Bar dataKey="valeur_median" radius={[0, 4, 4, 0]}>
                                    {stats.valeur_par_secteur.map((_, idx) => (
                                        <Cell key={idx} fill={VALEUR_SECTEUR_COLORS[idx % VALEUR_SECTEUR_COLORS.length]} />
                                    ))}
                                </Bar>
                            </BarChart>
                        </ResponsiveContainer>
                    </div>
                )}

                {/* Disclaimer */}
                <p className="text-xs text-muted-foreground italic border-t pt-3">
                    {stats.disclaimer}
                </p>
            </CardContent>
        </Card>
    );
}

// =============================================================================
// Composant — Carte par département
// =============================================================================

function CarteSection({ year }: { year: number }) {
    const [carteData, setCarteData] = useState<CarteData[]>([]);
    const [selectedDept, setSelectedDept] = useState<string | null>(null);
    const [loading, setLoading] = useState(true);

    useEffect(() => {
        setLoading(true);
        fetch(`/api/module-cessions/analyse/carte?year=${year}`)
            .then((r) => (r.ok ? r.json() : []))
            .then((d) => setCarteData(d))
            .catch(() => setCarteData([]))
            .finally(() => setLoading(false));
    }, [year]);

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    <Layers className="h-5 w-5" />
                    Activité M&A par département
                </CardTitle>
                <p className="text-sm text-muted-foreground">
                    Volume de cessions de fonds détectées par département en {year}
                </p>
            </CardHeader>
            <CardContent>
                {loading ? (
                    <div className="flex h-80 items-center justify-center text-sm text-muted-foreground">
                        Chargement de la carte…
                    </div>
                ) : (
                    <DepartementMapCessions
                        data={carteData}
                        selectedFamille={null}
                        selectedDept={selectedDept}
                        onSelectDept={setSelectedDept}
                    />
                )}
            </CardContent>
        </Card>
    );
}

// =============================================================================
// Composant — Méthodologie
// =============================================================================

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
                            <span className="rounded-full bg-green-100 px-2 py-0.5 text-xs text-green-700">Mesuré directement</span>
                            Cessions BODACC
                        </div>
                        <p className="text-xs leading-relaxed text-muted-foreground">
                            Les <strong>{stats.cessions_total.toLocaleString('fr-FR')} cessions</strong> sont
                            issues des annonces officielles BODACC A (Journal officiel des annonces légales),
                            filtrées sur <code className="rounded bg-muted px-1 text-xs">type_annonce = cession_fonds</code>,
                            hors rectificatifs et annulations.
                        </p>
                    </div>

                    <div className="rounded-lg border border-blue-200 bg-white p-4">
                        <div className="mb-2 flex items-center gap-2 font-semibold">
                            <span className="rounded-full bg-green-100 px-2 py-0.5 text-xs text-green-700">Mesuré directement</span>
                            Procédures collectives
                        </div>
                        <p className="text-xs leading-relaxed text-muted-foreground">
                            Les <strong>{stats.procedures_total.toLocaleString('fr-FR')} procédures</strong> proviennent
                            du scan BODACC (liquidations, redressements, sauvegardes) qualifiées par le moteur
                            de détection de la plateforme (<code className="rounded bg-muted px-1 text-xs">is_target = true</code>).
                        </p>
                    </div>

                    <div className="rounded-lg border border-orange-200 bg-white p-4">
                        <div className="mb-2 flex items-center gap-2 font-semibold">
                            <span className="rounded-full bg-orange-100 px-2 py-0.5 text-xs text-orange-700">Estimé</span>
                            Reprises judiciaires
                        </div>
                        <p className="text-xs leading-relaxed text-muted-foreground">
                            L'<strong>intersection ({stats.intersection_count} entreprises)</strong> est calculée
                            en croisant les SIREN des cessions BODACC avec ceux des entreprises en procédure
                            collective. Il s'agit d'une estimation : toutes ces correspondances ne sont pas
                            nécessairement des reprises judiciaires formalisées.
                        </p>
                    </div>

                    <div className="rounded-lg border border-orange-200 bg-white p-4">
                        <div className="mb-2 flex items-center gap-2 font-semibold">
                            <span className="rounded-full bg-orange-100 px-2 py-0.5 text-xs text-orange-700">Estimé</span>
                            Valeur de marché
                        </div>
                        <p className="text-xs leading-relaxed text-muted-foreground">
                            La valeur de marché est la somme des valorisations médianes des{' '}
                            <strong>{stats.nb_valorisees} entreprises</strong> de l'intersection disposant
                            d'une valorisation calculée. Elle repose sur le modèle de valorisation
                            interne (multiples effectifs / CA / patrimonial) et constitue une estimation
                            indicative, non une valeur de transaction.
                        </p>
                    </div>
                </div>

                <div className="flex items-start gap-2 rounded-lg border border-blue-200 bg-white p-3 text-xs text-muted-foreground">
                    <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-blue-400" />
                    <span>
                        Les secteurs sont dérivés du code NAF BODACC via un regroupement par famille.
                        La carte représente le volume de cessions par département de siège social.
                        Sources : BODACC (DILA), SIRENE (INSEE), modèle de valorisation Cimeo.
                    </span>
                </div>
            </CardContent>
        </Card>
    );
}

// =============================================================================
// Page principale
// =============================================================================

export default function SyntheseMarche() {
    const [selectedYear, setSelectedYear] = useState<number>(2025);
    const [stats, setStats]               = useState<SyntheseStats | null>(null);
    const [loading, setLoading]           = useState(true);

    const fetchStats = useCallback(async (year: number) => {
        setLoading(true);
        try {
            const res = await fetch(`/api/module-cessions/synthese?year=${year}`);
            if (res.ok) setStats(await res.json());
        } catch (err) {
            console.error('Erreur chargement synthèse:', err);
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => { fetchStats(selectedYear); }, [selectedYear]);

    if (loading) {
        return (
            <AppSidebarLayout>
                <div className="flex h-96 items-center justify-center">
                    <div className="text-center">
                        <div className="mx-auto mb-4 h-12 w-12 animate-spin rounded-full border-b-2 border-primary" />
                        <p className="text-muted-foreground">Chargement de la synthèse…</p>
                    </div>
                </div>
            </AppSidebarLayout>
        );
    }

    return (
        <AppSidebarLayout>
            <div className="space-y-6">
                {/* ── En-tête ── */}
                <div className="flex items-start justify-between flex-wrap gap-4">
                    <div>
                        <h1 className="text-3xl font-bold mb-1">
                            Synthèse Marché {selectedYear}
                        </h1>
                        <p className="text-muted-foreground">
                            Volume de cessions, procédures collectives et estimation de la valeur du marché M&A
                        </p>
                    </div>
                    <YearSelector selected={selectedYear} onChange={setSelectedYear} />
                </div>

                {stats && (
                    <>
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
                                            {stats.cessions_total.toLocaleString('fr-FR')}
                                        </p>
                                    </div>
                                </div>
                                {stats.evolution_cessions !== null && (
                                    <div className="mt-3">
                                        <EvolutionBadge value={stats.evolution_cessions} />
                                        <span className="ml-2 text-xs text-muted-foreground">
                                            vs {stats.cessions_prev_year.toLocaleString('fr-FR')} en {selectedYear - 1}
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
                                            {stats.procedures_total.toLocaleString('fr-FR')}
                                        </p>
                                    </div>
                                </div>
                                {stats.evolution_procedures !== null && (
                                    <div className="mt-3">
                                        <EvolutionBadge value={stats.evolution_procedures} />
                                        <span className="ml-2 text-xs text-muted-foreground">
                                            vs {stats.procedures_prev_year.toLocaleString('fr-FR')} en {selectedYear - 1}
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
                                            {stats.intersection_count.toLocaleString('fr-FR')}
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
                                    {formatValeur(stats.valeur_marche_min)} – {formatValeur(stats.valeur_marche_max)}
                                </p>
                                <p className="mt-1 inline-flex items-center gap-1 rounded-full bg-orange-100 px-2 py-0.5 text-xs font-medium text-orange-700">
                                    <AlertCircle className="h-3 w-3" />
                                    Estimation — {stats.taux_couverture ?? 0}% couverture
                                </p>
                            </div>
                        </div>

                        {/* ── Row 2 — Valeur de marché ── */}
                        <ValeurMarcheSection stats={stats} />

                        {/* ── Row 3 — Top secteurs ── */}
                        {(stats.top_secteurs ?? []).length > 0 && (
                            <TopSecteursChart data={stats.top_secteurs} />
                        )}

                        {/* ── Row 4 — Carte ── */}
                        <CarteSection year={selectedYear} />

                        {/* ── Row 5 — Méthodologie ── */}
                        <MethodologieBlock stats={stats} />
                    </>
                )}
            </div>
        </AppSidebarLayout>
    );
}
