import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { familleLabel } from '@/utils/nafUtils';
import { router } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowDown,
    ArrowUp,
    BarChart2,
    Building2,
    Clock,
    ExternalLink,
    FileSearch,
    Info,
    TrendingDown,
    TrendingUp,
    Zap,
} from 'lucide-react';
import { useState } from 'react';

// Types

interface VueEnsembleData {
    module_reprise: {
        total_companies: number;
        is_target: number;
        scored: number;
        valorisees: number;
        score_moyen: number;
        excellent: number;
        good: number;
        medium: number;
        low: number;
        inpi_enriched: number;
    };
    module_cessions: {
        year: number;
        cessions_total: number;
        cessions_judiciaires: number;
        cessions_amiables: number;
        modifications: number;
        radiations: number;
    };
    intersection: { count: number; pct_cessions: number };
    signaux_recents: {
        nouvelles_opportunites_7j: number;
        nouvelles_cessions_7j: number;
        derniere_maj_bodacc: string | null;
    };
}

interface SyntheseData {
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
    valeur_par_secteur: Array<{
        famille: string;
        valeur_min: number;
        valeur_median: number;
        valeur_max: number;
        nb_entreprises: number;
    }>;
    top_secteurs: Array<{ famille: string; count: number; pct: number }>;
    evolution_cessions: number | null;
    evolution_procedures: number | null;
}

// Constantes & helpers

const AVAILABLE_YEARS = [0, 2025, 2024, 2023, 2022];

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

function fmt(n: number): string {
    return n.toLocaleString('fr-FR');
}

function formatDate(iso: string | null): string {
    if (!iso) return '—';
    return new Date(iso).toLocaleDateString('fr-FR', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
    });
}

function formatValeur(val: number): string {
    if (val === 0) return '–';
    if (val >= 1_000_000) return `${(val / 1_000_000).toFixed(1)} M€`;
    if (val >= 1_000) return `${(val / 1_000).toFixed(0)} K€`;
    return `${val.toFixed(0)} €`;
}

// Sous-composants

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
                    {y === 0 ? 'Toutes' : y}
                </button>
            ))}
        </div>
    );
}

function EvolutionBadge({
    value,
    prevYear,
}: {
    value: number | null;
    prevYear: number;
}) {
    if (value === null) return null;
    const up = value >= 0;
    return (
        <span
            className={`inline-flex items-center gap-0.5 rounded-full px-2 py-0.5 text-xs font-medium ${
                up ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'
            }`}
        >
            {up ? (
                <ArrowUp className="h-3 w-3" />
            ) : (
                <ArrowDown className="h-3 w-3" />
            )}
            {Math.abs(value)}% vs {prevYear}
        </span>
    );
}

// Page principale

interface DashboardPageProps {
    vue_ensemble: VueEnsembleData;
    synthese: SyntheseData;
    year: number;
}

export default function ModuleCessionsDashboard({
    vue_ensemble,
    synthese,
    year: initialYear,
}: DashboardPageProps) {
    const [selectedYear, setSelectedYear] = useState(initialYear);
    const [loading, setLoading] = useState(false);

    const handleYearChange = (newYear: number) => {
        setSelectedYear(newYear);
        setLoading(true);
        router.visit('/module-cessions?year=' + newYear, {
            only: ['synthese', 'vue_ensemble'],
            preserveState: true,
            onFinish: () => setLoading(false),
        });
    };

    const signaux = vue_ensemble.signaux_recents;

    return (
        <AppSidebarLayout>
            <div className="space-y-6">
                {/* ── En-tête ── */}
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="mb-1 text-3xl font-bold">
                            Vue d'ensemble
                        </h1>
                        <p className="text-muted-foreground">
                            {selectedYear === 0
                                ? 'Toutes les années · Module Reprise M&A'
                                : `Marché des cessions ${selectedYear} · Module Reprise M&A`}
                        </p>
                    </div>
                    <div className="flex items-center gap-3">
                        <div className="flex items-center gap-1.5 rounded-full border bg-muted px-3 py-1.5 text-xs text-muted-foreground">
                            <Clock className="h-3 w-3" />
                            Dernière publi. BODACC :{' '}
                            {formatDate(signaux.derniere_maj_bodacc)}
                        </div>
                        <YearSelector
                            selected={selectedYear}
                            onChange={handleYearChange}
                        />
                    </div>
                </div>

                {/* ── KPIs principaux ── */}
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="rounded-lg border bg-card p-5 shadow-sm">
                        <div className="mb-3 flex items-center gap-3">
                            <div className="rounded-full bg-blue-500/10 p-2.5">
                                <TrendingUp className="h-5 w-5 text-blue-500" />
                            </div>
                            <p className="text-sm font-medium text-muted-foreground">
                                Cessions détectées
                            </p>
                        </div>
                        <p className="text-3xl font-bold text-blue-600 tabular-nums">
                            {loading ? '…' : fmt(synthese.cessions_total)}
                        </p>
                        {!loading && synthese.evolution_cessions != null && (
                            <div className="mt-2 flex items-center gap-2">
                                <EvolutionBadge
                                    value={synthese.evolution_cessions}
                                    prevYear={selectedYear - 1}
                                />
                                <span className="text-xs text-muted-foreground">
                                    vs {fmt(synthese.cessions_prev_year)} en{' '}
                                    {selectedYear - 1}
                                </span>
                            </div>
                        )}
                    </div>

                    <div className="rounded-lg border bg-card p-5 shadow-sm">
                        <div className="mb-3 flex items-center gap-3">
                            <div className="rounded-full bg-orange-500/10 p-2.5">
                                <Building2 className="h-5 w-5 text-orange-500" />
                            </div>
                            <p className="text-sm font-medium text-muted-foreground">
                                Procédures collectives
                            </p>
                        </div>
                        <p className="text-3xl font-bold text-orange-600 tabular-nums">
                            {loading ? '…' : fmt(synthese.procedures_total)}
                        </p>
                        {!loading && synthese.evolution_procedures != null && (
                            <div className="mt-2 flex items-center gap-2">
                                <EvolutionBadge
                                    value={synthese.evolution_procedures}
                                    prevYear={selectedYear - 1}
                                />
                                <span className="text-xs text-muted-foreground">
                                    vs {fmt(synthese.procedures_prev_year)} en{' '}
                                    {selectedYear - 1}
                                </span>
                            </div>
                        )}
                    </div>

                    <div className="rounded-lg border bg-card p-5 shadow-sm">
                        <div className="mb-3 flex items-center gap-3">
                            <div className="rounded-full bg-purple-500/10 p-2.5">
                                <TrendingDown className="h-5 w-5 text-purple-500" />
                            </div>
                            <p className="text-sm font-medium text-muted-foreground">
                                Reprises judiciaires
                            </p>
                        </div>
                        <p className="text-3xl font-bold text-purple-600 tabular-nums">
                            {loading ? '…' : fmt(synthese.intersection_count)}
                        </p>
                        {!loading &&
                            vue_ensemble.intersection.pct_cessions > 0 && (
                                <p className="mt-2 text-xs text-muted-foreground">
                                    <span className="font-medium text-purple-700">
                                        {vue_ensemble.intersection.pct_cessions}
                                        %
                                    </span>{' '}
                                    des cessions, en procédure collective
                                </p>
                            )}
                    </div>

                    <div className="rounded-lg border bg-card p-5 shadow-sm">
                        <div className="mb-3 flex items-center gap-3">
                            <div className="rounded-full bg-emerald-500/10 p-2.5">
                                <BarChart2 className="h-5 w-5 text-emerald-500" />
                            </div>
                            <p className="text-sm font-medium text-muted-foreground">
                                Valeur marché estimée
                            </p>
                        </div>
                        <p className="text-3xl font-bold text-emerald-600 tabular-nums">
                            {loading
                                ? '…'
                                : formatValeur(synthese.valeur_marche_median)}
                        </p>
                        {!loading && synthese.valeur_marche_median > 0 && (
                            <p className="mt-1 text-xs text-muted-foreground">
                                {formatValeur(synthese.valeur_marche_min)} –{' '}
                                {formatValeur(synthese.valeur_marche_max)}
                            </p>
                        )}
                        {!loading && (
                            <TooltipProvider>
                                <Tooltip>
                                    <TooltipTrigger asChild>
                                        <span className="mt-2 inline-flex cursor-help items-center gap-1 rounded-full bg-orange-100 px-2 py-0.5 text-xs font-medium text-orange-700">
                                            <AlertCircle className="h-3 w-3" />
                                            {synthese.taux_couverture}%
                                            couverture
                                        </span>
                                    </TooltipTrigger>
                                    <TooltipContent
                                        side="bottom"
                                        className="max-w-xs text-xs"
                                    >
                                        Basé sur {synthese.nb_valorisees}{' '}
                                        entreprises valorisées sur{' '}
                                        {synthese.intersection_count} détectées.
                                    </TooltipContent>
                                </Tooltip>
                            </TooltipProvider>
                        )}
                    </div>
                </div>

                {/* ── Signaux récents + Top secteurs ── */}
                <div className="grid gap-4 md:grid-cols-2">
                    {/* Signaux */}
                    <div className="rounded-lg border bg-card p-5 shadow-sm">
                        <div className="mb-4 flex items-center gap-2">
                            <Zap className="h-5 w-5 text-yellow-500" />
                            <h2 className="font-semibold">
                                Signaux récents (7 jours)
                            </h2>
                        </div>
                        <div className="space-y-3">
                            <div className="flex items-center gap-3 rounded-lg border border-green-100 bg-green-50 px-3 py-2.5">
                                <TrendingUp className="h-5 w-5 shrink-0 text-green-600" />
                                <div>
                                    <p className="text-2xl font-bold text-green-700 tabular-nums">
                                        +
                                        {fmt(signaux.nouvelles_opportunites_7j)}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        nouvelles reprises M&A
                                    </p>
                                </div>
                                <a
                                    href="/entreprises"
                                    className="ml-auto flex items-center gap-1 text-xs text-primary hover:underline"
                                >
                                    Voir <TrendingUp className="h-3 w-3" />
                                </a>
                            </div>
                            <div className="flex items-center gap-3 rounded-lg border border-blue-100 bg-blue-50 px-3 py-2.5">
                                <FileSearch className="h-5 w-5 shrink-0 text-blue-600" />
                                <div>
                                    <p className="text-2xl font-bold text-blue-700 tabular-nums">
                                        +{fmt(signaux.nouvelles_cessions_7j)}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        nouvelles cessions détectées
                                    </p>
                                </div>
                                <a
                                    href="/module-cessions/entreprises"
                                    className="ml-auto flex items-center gap-1 text-xs text-primary hover:underline"
                                >
                                    Voir <TrendingDown className="h-3 w-3" />
                                </a>
                            </div>
                        </div>
                    </div>

                    {/* Top secteurs */}
                    {synthese && (synthese.top_secteurs ?? []).length > 0 && (
                        <div className="rounded-lg border bg-card p-5 shadow-sm">
                            <div className="mb-4 flex items-center justify-between">
                                <div className="flex items-center gap-2">
                                    <BarChart2 className="h-5 w-5" />
                                    <h2 className="font-semibold">
                                        Top secteurs —{' '}
                                        {selectedYear === 0
                                            ? 'Toutes années'
                                            : selectedYear}
                                    </h2>
                                </div>
                                <a
                                    href="/module-cessions/analyse-sectorielle"
                                    className="inline-flex items-center gap-1.5 rounded-md border px-3 py-1.5 text-xs font-medium text-muted-foreground transition-colors hover:bg-muted"
                                >
                                    Détail <ExternalLink className="h-3 w-3" />
                                </a>
                            </div>
                            <div className="space-y-2.5">
                                {synthese.top_secteurs
                                    .slice(0, 5)
                                    .map((s, i) => (
                                        <div
                                            key={s.famille}
                                            className="flex items-center gap-3"
                                        >
                                            <span className="w-4 shrink-0 text-center text-xs font-bold text-muted-foreground">
                                                {i + 1}
                                            </span>
                                            <div className="min-w-0 flex-1">
                                                <div className="mb-0.5 flex items-center justify-between">
                                                    <span className="truncate text-sm">
                                                        {familleLabel(
                                                            s.famille,
                                                        )}
                                                    </span>
                                                    <span className="ml-2 shrink-0 text-sm font-semibold tabular-nums">
                                                        {fmt(s.count)}
                                                    </span>
                                                </div>
                                                <div className="h-1.5 overflow-hidden rounded-full bg-muted">
                                                    <div
                                                        className="h-full rounded-full transition-all duration-700"
                                                        style={{
                                                            width: `${s.pct}%`,
                                                            backgroundColor:
                                                                SECTEUR_COLORS[
                                                                    i
                                                                ],
                                                        }}
                                                    />
                                                </div>
                                            </div>
                                            <span className="w-9 shrink-0 text-right text-xs text-muted-foreground tabular-nums">
                                                {s.pct}%
                                            </span>
                                        </div>
                                    ))}
                            </div>
                        </div>
                    )}
                </div>

                {/* ── Méthodologie (accordéon discret) ── */}
                {synthese && (
                    <details className="group">
                        <summary className="flex cursor-pointer list-none items-center gap-2 rounded-lg border bg-blue-50/50 px-4 py-3 text-sm font-medium text-blue-800 transition-colors hover:bg-blue-50">
                            <Info className="h-4 w-4 shrink-0" />
                            Comment ces chiffres sont calculés
                            <span className="ml-auto text-xs text-blue-600 group-open:hidden">
                                Afficher
                            </span>
                            <span className="ml-auto hidden text-xs text-blue-600 group-open:inline">
                                Masquer
                            </span>
                        </summary>
                        <div className="mt-2 rounded-lg border border-blue-200 bg-blue-50/30 p-5">
                            <div className="grid gap-4 text-sm md:grid-cols-2">
                                {[
                                    {
                                        badge: 'Mesuré',
                                        badgeClass:
                                            'bg-green-100 text-green-700',
                                        title: 'Cessions BODACC',
                                        text: `Les ${fmt(synthese.cessions_total)} cessions sont issues des annonces officielles BODACC A, filtrées sur type_annonce = cession_fonds, hors rectificatifs et annulations.`,
                                    },
                                    {
                                        badge: 'Mesuré',
                                        badgeClass:
                                            'bg-green-100 text-green-700',
                                        title: 'Procédures collectives',
                                        text: `Les ${fmt(synthese.procedures_total)} procédures proviennent du scan BODACC (liquidations, redressements, sauvegardes) qualifiées par le moteur de détection (is_target = true).`,
                                    },
                                    {
                                        badge: 'Estimé',
                                        badgeClass:
                                            'bg-orange-100 text-orange-700',
                                        title: 'Reprises judiciaires',
                                        text: `L'intersection (${fmt(synthese.intersection_count)} entreprises) est calculée en croisant les SIREN des cessions BODACC avec ceux des entreprises en procédure collective.`,
                                    },
                                    {
                                        badge: 'Estimé',
                                        badgeClass:
                                            'bg-orange-100 text-orange-700',
                                        title: 'Valeur de marché',
                                        text: `La valeur est la somme des valorisations médianes des ${synthese.nb_valorisees} entreprises de l'intersection disposant d'une valorisation calculée (multiples effectifs / CA / patrimonial).`,
                                    },
                                ].map(({ badge, badgeClass, title, text }) => (
                                    <div
                                        key={title}
                                        className="rounded-lg border border-blue-200 bg-white p-4"
                                    >
                                        <div className="mb-2 flex items-center gap-2">
                                            <span
                                                className={`rounded-full px-2 py-0.5 text-xs ${badgeClass}`}
                                            >
                                                {badge}
                                            </span>
                                            <span className="text-sm font-semibold">
                                                {title}
                                            </span>
                                        </div>
                                        <p className="text-xs leading-relaxed text-muted-foreground">
                                            {text}
                                        </p>
                                    </div>
                                ))}
                            </div>
                            <p className="mt-3 flex items-start gap-2 text-xs text-muted-foreground">
                                <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-blue-400" />
                                Sources : BODACC (DILA), SIRENE (INSEE), modèle
                                de valorisation Cimeo.
                            </p>
                        </div>
                    </details>
                )}
            </div>
        </AppSidebarLayout>
    );
}
