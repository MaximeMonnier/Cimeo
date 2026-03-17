import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import {
    AlertCircle,
    ArrowDown,
    ArrowUp,
    BarChart2,
    Building2,
    CheckCircle2,
    Clock,
    CreditCard,
    Database,
    FileSearch,
    ExternalLink,
    GitMerge,
    Handshake,
    Info,
    TrendingDown,
    TrendingUp,
    XCircle,
    Zap,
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
        last_scan_date: string | null;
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
    scan_status: Array<{
        type_annonce: string;
        status: 'pending' | 'running' | 'done' | 'failed';
        scan_year: number;
        total_records_found: number | null;
        completed_at: string | null;
    }>;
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

// =============================================================================
// Constantes & helpers
// =============================================================================

const AVAILABLE_YEARS = [2025, 2024];

const SECTEUR_COLORS = [
    '#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6',
    '#06b6d4', '#f97316', '#84cc16', '#ec4899', '#6b7280',
];

const SCAN_TYPE_LABELS: Record<string, string> = {
    bodacc_a:       'BODACC A — Cessions / Ventes de fonds',
    bodacc_b_modif: 'BODACC B — Modifications de dirigeants',
    bodacc_b_rad:   'BODACC B — Radiations / Dissolutions',
};

function fmt(n: number): string {
    return n.toLocaleString('fr-FR');
}

function pct(part: number, total: number): string {
    if (total === 0) return '0%';
    return `${Math.round(part / total * 100)}%`;
}

function formatDate(iso: string | null): string {
    if (!iso) return '—';
    return new Date(iso).toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric' });
}

function formatValeur(val: number): string {
    if (val === 0) return '–';
    if (val >= 1_000_000) return `${(val / 1_000_000).toFixed(1)} M€`;
    if (val >= 1_000) return `${(val / 1_000).toFixed(0)} K€`;
    return `${val.toFixed(0)} €`;
}

const tooltipChartStyle = {
    backgroundColor: 'hsl(var(--card))',
    border: '1px solid hsl(var(--border))',
    borderRadius: '6px',
    fontSize: '12px',
};

// =============================================================================
// Sous-composants UI
// =============================================================================

function YearSelector({ selected, onChange }: { selected: number; onChange: (y: number) => void }) {
    return (
        <div className="flex items-center gap-1 rounded-lg border bg-muted p-1">
            {AVAILABLE_YEARS.map(y => (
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

function EvolutionBadge({ value, prevYear }: { value: number | null; prevYear: number }) {
    if (value === null) return null;
    const up = value >= 0;
    return (
        <span className={`inline-flex items-center gap-0.5 rounded-full px-2 py-0.5 text-xs font-medium ${
            up ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'
        }`}>
            {up ? <ArrowUp className="h-3 w-3" /> : <ArrowDown className="h-3 w-3" />}
            {Math.abs(value)}% vs {prevYear}
        </span>
    );
}

function FunnelBar({ label, value, max, color }: { label: string; value: number; max: number; color: string }) {
    const w = max > 0 ? Math.max(2, Math.round(value / max * 100)) : 0;
    return (
        <div className="flex items-center gap-3">
            <span className="w-52 shrink-0 text-sm text-muted-foreground text-right">{label}</span>
            <div className="flex-1 h-6 rounded bg-muted overflow-hidden">
                <div className={`h-full rounded transition-all duration-700 ${color}`} style={{ width: `${w}%` }} />
            </div>
            <span className="w-28 shrink-0 text-sm font-semibold tabular-nums">{fmt(value)}</span>
        </div>
    );
}

function ScoreBlock({ label, count, total, bgClass, textClass, borderClass, barClass }: {
    label: string; count: number; total: number;
    bgClass: string; textClass: string; borderClass: string; barClass: string;
}) {
    const p = total > 0 ? Math.round(count / total * 100) : 0;
    return (
        <div className={`rounded-lg border p-4 ${bgClass} ${borderClass}`}>
            <p className="text-xs text-muted-foreground mb-1">{label}</p>
            <p className={`text-2xl font-bold tabular-nums ${textClass}`}>{fmt(count)}</p>
            <p className="text-xs text-muted-foreground mb-2">{p}% des scorées</p>
            <div className="h-1.5 rounded-full bg-white/60 overflow-hidden">
                <div className={`h-full rounded-full ${barClass}`} style={{ width: `${p}%` }} />
            </div>
        </div>
    );
}

// =============================================================================
// Page principale
// =============================================================================

export default function ModuleCessionsDashboard() {
    const [selectedYear,  setSelectedYear]  = useState(2025);
    const [ensemble,      setEnsemble]      = useState<VueEnsembleData | null>(null);
    const [synthese,      setSynthese]      = useState<SyntheseData | null>(null);
    const [loadingInit,   setLoadingInit]   = useState(true);
    const [loadingSynth,  setLoadingSynth]  = useState(false);
    const [loadedAt]                        = useState(new Date());

    // Chargement de la synthèse (dépend de l'année)
    const fetchSynthese = useCallback(async (year: number) => {
        setLoadingSynth(true);
        try {
            const res = await fetch(`/api/module-cessions/synthese?year=${year}`);
            if (res.ok) setSynthese(await res.json());
        } catch (err) {
            console.error('Erreur synthèse:', err);
        } finally {
            setLoadingSynth(false);
        }
    }, []);

    // Chargement initial : vue-ensemble (cross-module, fixe) + synthèse 2025
    useEffect(() => {
        Promise.all([
            fetch('/api/module-cessions/vue-ensemble').then(r => r.ok ? r.json() : null),
            fetch('/api/module-cessions/synthese?year=2025').then(r => r.ok ? r.json() : null),
        ]).then(([ens, synth]) => {
            if (ens)   setEnsemble(ens);
            if (synth) setSynthese(synth);
        }).finally(() => setLoadingInit(false));
    }, []);

    // Re-fetch synthèse quand l'année change (après init)
    useEffect(() => {
        if (!loadingInit) fetchSynthese(selectedYear);
    }, [selectedYear]);

    if (loadingInit) {
        return (
            <AppSidebarLayout>
                <div className="flex h-96 items-center justify-center">
                    <div className="text-center">
                        <div className="mx-auto mb-4 h-12 w-12 animate-spin rounded-full border-b-2 border-primary" />
                        <p className="text-muted-foreground">Chargement du tableau de bord…</p>
                    </div>
                </div>
            </AppSidebarLayout>
        );
    }

    if (!ensemble) {
        return (
            <AppSidebarLayout>
                <div className="flex h-96 items-center justify-center">
                    <p className="text-muted-foreground">Impossible de charger les données.</p>
                </div>
            </AppSidebarLayout>
        );
    }

    const mr            = ensemble.module_reprise;
    const mc            = ensemble.module_cessions;
    const signaux       = ensemble.signaux_recents;
    const scan_status   = ensemble.scan_status;
    const totalScored   = mr.excellent + mr.good + mr.medium + mr.low;
    const funnelMax     = mc.cessions_total + mc.modifications + mc.radiations;
    const goodPlusExc   = mr.good + mr.excellent;

    return (
        <AppSidebarLayout>
            <div className="space-y-6">

                {/* ── En-tête ── */}
                <div className="flex items-start justify-between flex-wrap gap-4">
                    <div>
                        <h1 className="text-3xl font-bold mb-1">Vue d'ensemble</h1>
                        <p className="text-muted-foreground">
                            Module Reprise M&A · Marché Cessions {selectedYear} · État de la plateforme
                        </p>
                    </div>
                    <div className="flex items-center gap-3 flex-wrap">
                        <div className="flex items-center gap-1.5 rounded-full border bg-muted px-3 py-1.5 text-xs text-muted-foreground">
                            <Clock className="h-3 w-3" />
                            {loadedAt.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })}
                        </div>
                        <YearSelector selected={selectedYear} onChange={setSelectedYear} />
                    </div>
                </div>

                {/* ══════════════════════════════════════════════════════════════
                    SECTION 1 — KPIs du marché {selectedYear} (avec évolution)
                ══════════════════════════════════════════════════════════════ */}
                <div>
                    <h2 className="text-xs font-semibold uppercase tracking-wider text-muted-foreground mb-3">
                        Marché {selectedYear}
                    </h2>
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">

                        {/* Cessions détectées */}
                        <div className="rounded-lg border bg-card p-5 shadow-sm">
                            <div className="flex items-center gap-3 mb-3">
                                <div className="rounded-full bg-blue-500/10 p-2.5">
                                    <TrendingUp className="h-5 w-5 text-blue-500" />
                                </div>
                                <p className="text-sm font-medium text-muted-foreground">Cessions détectées</p>
                            </div>
                            <p className="text-3xl font-bold text-blue-600 tabular-nums">
                                {synthese ? fmt(synthese.cessions_total) : '—'}
                            </p>
                            {synthese?.evolution_cessions !== undefined && (
                                <div className="mt-2 flex items-center gap-2">
                                    <EvolutionBadge value={synthese.evolution_cessions} prevYear={selectedYear - 1} />
                                    <span className="text-xs text-muted-foreground">
                                        vs {synthese ? fmt(synthese.cessions_prev_year) : '—'} en {selectedYear - 1}
                                    </span>
                                </div>
                            )}
                        </div>

                        {/* Procédures collectives */}
                        <div className="rounded-lg border bg-card p-5 shadow-sm">
                            <div className="flex items-center gap-3 mb-3">
                                <div className="rounded-full bg-orange-500/10 p-2.5">
                                    <Building2 className="h-5 w-5 text-orange-500" />
                                </div>
                                <p className="text-sm font-medium text-muted-foreground">Procédures collectives</p>
                            </div>
                            <p className="text-3xl font-bold text-orange-600 tabular-nums">
                                {synthese ? fmt(synthese.procedures_total) : '—'}
                            </p>
                            {synthese?.evolution_procedures !== undefined && (
                                <div className="mt-2 flex items-center gap-2">
                                    <EvolutionBadge value={synthese.evolution_procedures} prevYear={selectedYear - 1} />
                                    <span className="text-xs text-muted-foreground">
                                        vs {synthese ? fmt(synthese.procedures_prev_year) : '—'} en {selectedYear - 1}
                                    </span>
                                </div>
                            )}
                        </div>

                        {/* Reprises judiciaires (intersection) */}
                        <div className="rounded-lg border bg-card p-5 shadow-sm">
                            <div className="flex items-center gap-3 mb-3">
                                <div className="rounded-full bg-purple-500/10 p-2.5">
                                    <GitMerge className="h-5 w-5 text-purple-500" />
                                </div>
                                <p className="text-sm font-medium text-muted-foreground">Reprises judiciaires</p>
                            </div>
                            <p className="text-3xl font-bold text-purple-600 tabular-nums">
                                {synthese ? fmt(synthese.intersection_count) : '—'}
                            </p>
                            <p className="mt-2 text-xs text-muted-foreground">
                                entreprises en cession <strong>ET</strong> en procédure collective
                            </p>
                        </div>

                        {/* Valeur de marché estimée */}
                        <div className="rounded-lg border bg-card p-5 shadow-sm">
                            <div className="flex items-center gap-3 mb-3">
                                <div className="rounded-full bg-emerald-500/10 p-2.5">
                                    <BarChart2 className="h-5 w-5 text-emerald-500" />
                                </div>
                                <p className="text-sm font-medium text-muted-foreground">Valeur marché estimée</p>
                            </div>
                            <p className="text-3xl font-bold text-emerald-600 tabular-nums">
                                {synthese ? formatValeur(synthese.valeur_marche_median) : '—'}
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {synthese ? `${formatValeur(synthese.valeur_marche_min)} – ${formatValeur(synthese.valeur_marche_max)}` : ''}
                            </p>
                            {synthese && (
                                <TooltipProvider>
                                    <Tooltip>
                                        <TooltipTrigger asChild>
                                            <span className="mt-2 inline-flex cursor-help items-center gap-1 rounded-full bg-orange-100 px-2 py-0.5 text-xs font-medium text-orange-700">
                                                <AlertCircle className="h-3 w-3" />
                                                Estimation — {synthese.taux_couverture}% couv.
                                            </span>
                                        </TooltipTrigger>
                                        <TooltipContent side="bottom" className="max-w-xs text-xs">
                                            Basé sur {synthese.nb_valorisees} entreprises valorisées sur {synthese.intersection_count} détectées.
                                        </TooltipContent>
                                    </Tooltip>
                                </TooltipProvider>
                            )}
                        </div>
                    </div>
                </div>

                {/* ══════════════════════════════════════════════════════════════
                    SECTION 2 — Les deux modules côte à côte
                ══════════════════════════════════════════════════════════════ */}
                <div>
                    <h2 className="text-xs font-semibold uppercase tracking-wider text-muted-foreground mb-3">
                        Modules
                    </h2>
                    <div className="grid gap-4 md:grid-cols-2">

                        {/* Module Reprise */}
                        <Card className="border-blue-200">
                            <CardHeader className="pb-3 border-b border-blue-100 bg-blue-50 rounded-t-lg">
                                <CardTitle className="flex items-center gap-2 text-blue-800 text-base">
                                    <TrendingUp className="h-4 w-4" />
                                    Module Reprise M&A
                                    <span className="ml-auto text-xs font-normal text-blue-600">Données actuelles</span>
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="pt-4 space-y-2.5 text-sm">
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">Entreprises en base</span>
                                    <span className="font-semibold tabular-nums">{fmt(mr.total_companies)}</span>
                                </div>
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">Cibles M&A (is_target)</span>
                                    <span className="font-semibold tabular-nums">{fmt(mr.is_target)}</span>
                                </div>
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">Scorées</span>
                                    <span className="font-semibold tabular-nums">
                                        {fmt(mr.scored)}
                                        <span className="text-muted-foreground font-normal ml-1">({pct(mr.scored, mr.is_target)})</span>
                                    </span>
                                </div>
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">Score moyen</span>
                                    <span className="font-semibold">{mr.score_moyen}/100</span>
                                </div>
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">Excellentes (≥ 75)</span>
                                    <span className="font-semibold text-green-600 tabular-nums">{fmt(mr.excellent)}</span>
                                </div>
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">Valorisées</span>
                                    <span className="font-semibold tabular-nums">{fmt(mr.valorisees)}</span>
                                </div>
                                <div className="pt-1 border-t">
                                    <a href="/entreprises" className="inline-flex items-center gap-1 text-xs text-primary hover:underline">
                                        Voir les opportunités <TrendingUp className="h-3 w-3" />
                                    </a>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Module Cessions */}
                        <Card className="border-orange-200">
                            <CardHeader className="pb-3 border-b border-orange-100 bg-orange-50 rounded-t-lg">
                                <CardTitle className="flex items-center gap-2 text-orange-800 text-base">
                                    <TrendingDown className="h-4 w-4" />
                                    Module Cessions
                                    <span className="ml-auto text-xs font-normal text-orange-600">{selectedYear}</span>
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="pt-4 space-y-2.5 text-sm">
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">Annonces BODACC scannées</span>
                                    <span className="font-semibold tabular-nums">{fmt(funnelMax)}</span>
                                </div>
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">Cessions de fonds</span>
                                    <span className="font-semibold tabular-nums">{fmt(mc.cessions_total)}</span>
                                </div>
                                <div className="pl-3 space-y-1 text-xs text-muted-foreground border-l-2 border-orange-100">
                                    <div className="flex justify-between">
                                        <span>dont judiciaires</span>
                                        <span className="font-medium text-red-600">{fmt(mc.cessions_judiciaires)}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span>dont amiables</span>
                                        <span className="font-medium text-green-600">{fmt(mc.cessions_amiables)}</span>
                                    </div>
                                </div>
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">Modifications dirigeants</span>
                                    <span className="font-semibold tabular-nums">{fmt(mc.modifications)}</span>
                                </div>
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">Radiations / Dissolutions</span>
                                    <span className="font-semibold tabular-nums">{fmt(mc.radiations)}</span>
                                </div>
                                <div className="pt-1 border-t">
                                    <a href="/module-cessions/entreprises" className="inline-flex items-center gap-1 text-xs text-primary hover:underline">
                                        Voir le tableau <TrendingDown className="h-3 w-3" />
                                    </a>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                </div>

                {/* ══════════════════════════════════════════════════════════════
                    SECTION 3 — Entonnoir de qualification
                ══════════════════════════════════════════════════════════════ */}
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Handshake className="h-5 w-5" />
                            Entonnoir de qualification
                        </CardTitle>
                        <p className="text-sm text-muted-foreground">
                            De la détection BODACC jusqu'aux opportunités M&A exploitables
                        </p>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        <FunnelBar label="Annonces BODACC scannées"  value={funnelMax}           max={funnelMax} color="bg-slate-400" />
                        <FunnelBar label="Entreprises identifiées"   value={mr.total_companies}  max={funnelMax} color="bg-blue-400" />
                        <FunnelBar label="Cibles M&A (is_target)"   value={mr.is_target}         max={funnelMax} color="bg-blue-500" />
                        <FunnelBar label="Scorées"                   value={mr.scored}            max={funnelMax} color="bg-indigo-500" />
                        <FunnelBar label="Opportunités (≥ 60)"       value={goodPlusExc}          max={funnelMax} color="bg-teal-500" />
                        <FunnelBar label="Excellentes (≥ 75)"        value={mr.excellent}         max={funnelMax} color="bg-green-500" />
                    </CardContent>
                </Card>

                {/* ══════════════════════════════════════════════════════════════
                    SECTION 4 — Distribution scores + Valeur marché détaillée
                ══════════════════════════════════════════════════════════════ */}
                <div className="grid gap-4 lg:grid-cols-2">

                    {/* Distribution des scores */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Database className="h-5 w-5" />
                                Distribution des scores M&A
                            </CardTitle>
                            <p className="text-sm text-muted-foreground">
                                {fmt(totalScored)} scorées sur {fmt(mr.is_target)} cibles
                            </p>
                        </CardHeader>
                        <CardContent>
                            <div className="grid grid-cols-2 gap-3">
                                <ScoreBlock label="Excellent (≥ 75)" count={mr.excellent} total={totalScored}
                                    bgClass="bg-green-50" textClass="text-green-700" borderClass="border-green-200" barClass="bg-green-500" />
                                <ScoreBlock label="Good (60 – 74)" count={mr.good} total={totalScored}
                                    bgClass="bg-blue-50" textClass="text-blue-700" borderClass="border-blue-200" barClass="bg-blue-500" />
                                <ScoreBlock label="Medium (40 – 59)" count={mr.medium} total={totalScored}
                                    bgClass="bg-yellow-50" textClass="text-yellow-700" borderClass="border-yellow-200" barClass="bg-yellow-500" />
                                <ScoreBlock label="Low (< 40)" count={mr.low} total={totalScored}
                                    bgClass="bg-red-50" textClass="text-red-700" borderClass="border-red-200" barClass="bg-red-400" />
                            </div>
                        </CardContent>
                    </Card>

                    {/* Valeur estimée du marché — fourchette détaillée */}
                    <Card className="border-emerald-200">
                        <CardHeader>
                            <div className="flex items-start justify-between gap-3">
                                <div>
                                    <CardTitle className="flex items-center gap-2 text-base">
                                        <BarChart2 className="h-5 w-5 text-emerald-600" />
                                        Valeur estimée du marché
                                    </CardTitle>
                                    <p className="text-sm text-muted-foreground mt-1">
                                        Somme des valorisations médianes des reprises judiciaires
                                    </p>
                                </div>
                                {synthese && (
                                    <TooltipProvider>
                                        <Tooltip>
                                            <TooltipTrigger asChild>
                                                <span className="inline-flex cursor-help items-center gap-1 rounded-full border border-orange-300 bg-orange-100 px-2.5 py-1 text-xs font-semibold text-orange-700 shrink-0">
                                                    <AlertCircle className="h-3 w-3" />
                                                    {synthese.taux_couverture}% couverture
                                                </span>
                                            </TooltipTrigger>
                                            <TooltipContent side="bottom" className="max-w-xs text-xs">
                                                {synthese.disclaimer}
                                            </TooltipContent>
                                        </Tooltip>
                                    </TooltipProvider>
                                )}
                            </div>
                        </CardHeader>
                        <CardContent>
                            {synthese && synthese.valeur_marche_median > 0 ? (
                                <div className="grid grid-cols-3 gap-3">
                                    <div className="rounded-lg border bg-muted/30 p-3 text-center">
                                        <p className="text-xs text-muted-foreground mb-1">Basse</p>
                                        <p className="text-xl font-bold text-emerald-500 tabular-nums">
                                            {formatValeur(synthese.valeur_marche_min)}
                                        </p>
                                    </div>
                                    <div className="rounded-lg border-2 border-emerald-400 bg-emerald-50 p-3 text-center">
                                        <p className="text-xs font-medium text-emerald-700 mb-1">Médiane</p>
                                        <p className="text-2xl font-bold text-emerald-600 tabular-nums">
                                            {formatValeur(synthese.valeur_marche_median)}
                                        </p>
                                    </div>
                                    <div className="rounded-lg border bg-muted/30 p-3 text-center">
                                        <p className="text-xs text-muted-foreground mb-1">Haute</p>
                                        <p className="text-xl font-bold text-emerald-500 tabular-nums">
                                            {formatValeur(synthese.valeur_marche_max)}
                                        </p>
                                    </div>
                                </div>
                            ) : (
                                <div className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                                    {loadingSynth ? 'Chargement…' : 'Aucune valorisation disponible'}
                                </div>
                            )}

                            {/* Top 5 secteurs par valeur */}
                            {synthese && (synthese.valeur_par_secteur ?? []).length > 0 && (
                                <div className="mt-4">
                                    <p className="text-xs font-semibold text-muted-foreground mb-2">Top 5 secteurs par valeur médiane</p>
                                    <ResponsiveContainer width="100%" height={180}>
                                        <BarChart data={synthese.valeur_par_secteur} layout="vertical"
                                            margin={{ top: 0, right: 50, left: 130, bottom: 0 }}>
                                            <CartesianGrid strokeDasharray="3 3" horizontal={false} />
                                            <XAxis type="number" style={{ fontSize: '10px' }} tickLine={false} axisLine={false}
                                                tickFormatter={(v: number) => formatValeur(v)} />
                                            <YAxis type="category" dataKey="famille" width={125} style={{ fontSize: '10px' }}
                                                tickLine={false} axisLine={false} />
                                            <RechartsTooltip contentStyle={tooltipChartStyle}
                                                formatter={(v: number, _: string, e) => [
                                                    `${formatValeur(v)} (${e.payload.nb_entreprises} ent.)`, 'Valeur médiane'
                                                ]} />
                                            <Bar dataKey="valeur_median" radius={[0, 4, 4, 0]}>
                                                {synthese.valeur_par_secteur.map((_, i) => (
                                                    <Cell key={i} fill={SECTEUR_COLORS[i % SECTEUR_COLORS.length]} />
                                                ))}
                                            </Bar>
                                        </BarChart>
                                    </ResponsiveContainer>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>

                {/* ══════════════════════════════════════════════════════════════
                    SECTION 5 — Aperçu sectoriel (résumé + lien)
                ══════════════════════════════════════════════════════════════ */}
                {synthese && (synthese.top_secteurs ?? []).length > 0 && (
                    <Card>
                        <CardHeader className="pb-3">
                            <div className="flex items-center justify-between flex-wrap gap-2">
                                <CardTitle className="flex items-center gap-2">
                                    <BarChart2 className="h-5 w-5" />
                                    Aperçu sectoriel — {selectedYear}
                                </CardTitle>
                                <a
                                    href="/module-cessions/analyse-sectorielle"
                                    className="inline-flex items-center gap-1.5 rounded-md border px-3 py-1.5 text-xs font-medium text-muted-foreground hover:bg-muted transition-colors"
                                >
                                    Analyse complète
                                    <ExternalLink className="h-3 w-3" />
                                </a>
                            </div>
                            <p className="text-sm text-muted-foreground">
                                Top secteurs par volume de cessions — détail et carte disponibles dans l'Analyse Sectorielle
                            </p>
                        </CardHeader>
                        <CardContent>
                            <div className="space-y-2">
                                {synthese.top_secteurs.slice(0, 5).map((s, i) => (
                                    <div key={s.famille} className="flex items-center gap-3">
                                        <span className="w-5 shrink-0 text-center text-xs font-bold text-muted-foreground">
                                            #{i + 1}
                                        </span>
                                        <div className="flex-1 min-w-0">
                                            <div className="flex items-center justify-between mb-0.5">
                                                <span className="text-sm truncate">{s.famille}</span>
                                                <span className="ml-2 shrink-0 text-sm font-semibold tabular-nums">{fmt(s.count)}</span>
                                            </div>
                                            <div className="h-1.5 rounded-full bg-muted overflow-hidden">
                                                <div
                                                    className="h-full rounded-full transition-all duration-700"
                                                    style={{
                                                        width: `${s.pct}%`,
                                                        backgroundColor: SECTEUR_COLORS[i % SECTEUR_COLORS.length],
                                                    }}
                                                />
                                            </div>
                                        </div>
                                        <span className="w-10 shrink-0 text-right text-xs text-muted-foreground tabular-nums">
                                            {s.pct}%
                                        </span>
                                    </div>
                                ))}
                            </div>
                            {synthese.top_secteurs.length > 5 && (
                                <p className="mt-3 text-xs text-muted-foreground text-center">
                                    +{synthese.top_secteurs.length - 5} autres secteurs —{' '}
                                    <a href="/module-cessions/analyse-sectorielle" className="underline underline-offset-2 hover:text-foreground">
                                        voir le détail complet avec carte
                                    </a>
                                </p>
                            )}
                        </CardContent>
                    </Card>
                )}

                {/* ══════════════════════════════════════════════════════════════
                    SECTION 7 — Signaux récents + État de la donnée
                ══════════════════════════════════════════════════════════════ */}
                <div className="grid gap-4 md:grid-cols-2">

                    <Card>
                        <CardHeader className="pb-3">
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Zap className="h-5 w-5 text-yellow-500" />
                                Signaux récents (7 derniers jours)
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <div className="flex items-center gap-3 rounded-lg bg-green-50 border border-green-100 px-3 py-2.5">
                                <TrendingUp className="h-5 w-5 text-green-600 shrink-0" />
                                <div>
                                    <p className="text-2xl font-bold text-green-700 tabular-nums">
                                        +{fmt(signaux.nouvelles_opportunites_7j)}
                                    </p>
                                    <p className="text-xs text-muted-foreground">nouvelles opportunités M&A</p>
                                </div>
                            </div>
                            <div className="flex items-center gap-3 rounded-lg bg-blue-50 border border-blue-100 px-3 py-2.5">
                                <FileSearch className="h-5 w-5 text-blue-600 shrink-0" />
                                <div>
                                    <p className="text-2xl font-bold text-blue-700 tabular-nums">
                                        +{fmt(signaux.nouvelles_cessions_7j)}
                                    </p>
                                    <p className="text-xs text-muted-foreground">nouvelles cessions détectées</p>
                                </div>
                            </div>
                            <div className="flex items-center gap-2 text-xs text-muted-foreground pt-1">
                                <Clock className="h-3 w-3 shrink-0" />
                                Dernière publication BODACC : {formatDate(signaux.derniere_maj_bodacc)}
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-3">
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Database className="h-5 w-5" />
                                État de la donnée
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            <div className="flex items-center justify-between">
                                <div className="flex items-center gap-2 text-muted-foreground">
                                    <CheckCircle2 className="h-4 w-4 text-green-500" />
                                    Dernier scan BODACC
                                </div>
                                <span className="font-medium">{formatDate(signaux.derniere_maj_bodacc)}</span>
                            </div>
                            <div className="flex items-center justify-between">
                                <div className="flex items-center gap-2 text-muted-foreground">
                                    <CreditCard className="h-4 w-4 text-blue-500" />
                                    Budget Pappers
                                    <TooltipProvider>
                                        <Tooltip>
                                            <TooltipTrigger><Info className="h-3 w-3 cursor-help" /></TooltipTrigger>
                                            <TooltipContent className="text-xs">Mis à jour manuellement</TooltipContent>
                                        </Tooltip>
                                    </TooltipProvider>
                                </div>
                                <span className="font-medium text-blue-600">~552€</span>
                            </div>
                            {[
                                { label: 'Couverture SIRENE', value: 100, color: 'bg-green-500', text: 'text-green-600' },
                                { label: 'Couverture INPI', value: 3.1, color: 'bg-purple-500', text: 'text-purple-600' },
                                { label: 'Valorisations', value: mr.scored > 0 ? Math.round(mr.valorisees / mr.scored * 100) : 0, color: 'bg-indigo-500', text: 'text-indigo-600' },
                            ].map(({ label, value, color, text }) => (
                                <div key={label}>
                                    <div className="flex justify-between mb-1">
                                        <span className="text-muted-foreground">{label}</span>
                                        <span className={`font-medium ${text}`}>{value}%</span>
                                    </div>
                                    <div className="h-1.5 rounded-full bg-muted overflow-hidden">
                                        <div className={`h-full rounded-full ${color}`} style={{ width: `${value}%` }} />
                                    </div>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                </div>

                {/* ══════════════════════════════════════════════════════════════
                    SECTION 8 — Scan monitoring compact
                ══════════════════════════════════════════════════════════════ */}
                <Card>
                    <CardHeader className="pb-3">
                        <CardTitle className="flex items-center gap-2 text-base">
                            <FileSearch className="h-5 w-5" />
                            État des scans BODACC 2025
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        {scan_status.length === 0 ? (
                            <p className="text-sm text-muted-foreground">Aucun scan enregistré pour 2025.</p>
                        ) : (
                            <div className="divide-y">
                                {scan_status.map((job, i) => (
                                    <div key={i} className="flex items-center gap-3 py-2.5 flex-wrap">
                                        {job.status === 'done'
                                            ? <CheckCircle2 className="h-4 w-4 text-green-500 shrink-0" />
                                            : job.status === 'failed'
                                                ? <XCircle className="h-4 w-4 text-red-500 shrink-0" />
                                                : <Clock className="h-4 w-4 text-gray-400 shrink-0" />}
                                        <span className="flex-1 text-sm text-muted-foreground">
                                            {SCAN_TYPE_LABELS[job.type_annonce] ?? job.type_annonce}
                                        </span>
                                        <span className={`inline-flex items-center rounded-full border px-2 py-0.5 text-xs font-medium ${
                                            job.status === 'done'    ? 'bg-green-50 text-green-700 border-green-200' :
                                            job.status === 'failed'  ? 'bg-red-50 text-red-700 border-red-200' :
                                            job.status === 'running' ? 'bg-blue-50 text-blue-700 border-blue-200 animate-pulse' :
                                            'bg-gray-50 text-gray-500 border-gray-200'
                                        }`}>
                                            {job.status === 'done' ? 'Terminé' : job.status === 'failed' ? 'Échoué' : job.status === 'running' ? 'En cours' : 'En attente'}
                                        </span>
                                        {job.total_records_found != null && (
                                            <span className="text-xs text-muted-foreground tabular-nums">
                                                {fmt(job.total_records_found)} ann.
                                            </span>
                                        )}
                                        {job.completed_at && (
                                            <span className="text-xs text-muted-foreground">{formatDate(job.completed_at)}</span>
                                        )}
                                    </div>
                                ))}
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* ══════════════════════════════════════════════════════════════
                    SECTION 9 — Méthodologie (accordéon discret)
                ══════════════════════════════════════════════════════════════ */}
                {synthese && (
                    <details className="group">
                        <summary className="flex cursor-pointer list-none items-center gap-2 rounded-lg border bg-blue-50/50 px-4 py-3 text-sm font-medium text-blue-800 hover:bg-blue-50 transition-colors">
                            <Info className="h-4 w-4 shrink-0" />
                            Comment ces chiffres sont calculés
                            <span className="ml-auto text-xs text-blue-600 group-open:hidden">Afficher</span>
                            <span className="ml-auto text-xs text-blue-600 hidden group-open:inline">Masquer</span>
                        </summary>
                        <div className="mt-2 rounded-lg border border-blue-200 bg-blue-50/30 p-5">
                            <div className="grid gap-4 md:grid-cols-2 text-sm">
                                {[
                                    {
                                        badge: 'Mesuré', badgeClass: 'bg-green-100 text-green-700',
                                        title: 'Cessions BODACC',
                                        text: `Les ${fmt(synthese.cessions_total)} cessions sont issues des annonces officielles BODACC A, filtrées sur type_annonce = cession_fonds, hors rectificatifs et annulations.`,
                                    },
                                    {
                                        badge: 'Mesuré', badgeClass: 'bg-green-100 text-green-700',
                                        title: 'Procédures collectives',
                                        text: `Les ${fmt(synthese.procedures_total)} procédures proviennent du scan BODACC (liquidations, redressements, sauvegardes) qualifiées par le moteur de détection (is_target = true).`,
                                    },
                                    {
                                        badge: 'Estimé', badgeClass: 'bg-orange-100 text-orange-700',
                                        title: 'Reprises judiciaires',
                                        text: `L'intersection (${fmt(synthese.intersection_count)} entreprises) est calculée en croisant les SIREN des cessions BODACC avec ceux des entreprises en procédure collective.`,
                                    },
                                    {
                                        badge: 'Estimé', badgeClass: 'bg-orange-100 text-orange-700',
                                        title: 'Valeur de marché',
                                        text: `La valeur est la somme des valorisations médianes des ${synthese.nb_valorisees} entreprises de l'intersection disposant d'une valorisation calculée (multiples effectifs / CA / patrimonial).`,
                                    },
                                ].map(({ badge, badgeClass, title, text }) => (
                                    <div key={title} className="rounded-lg border border-blue-200 bg-white p-4">
                                        <div className="mb-2 flex items-center gap-2">
                                            <span className={`rounded-full px-2 py-0.5 text-xs ${badgeClass}`}>{badge}</span>
                                            <span className="font-semibold text-sm">{title}</span>
                                        </div>
                                        <p className="text-xs leading-relaxed text-muted-foreground">{text}</p>
                                    </div>
                                ))}
                            </div>
                            <p className="mt-3 flex items-start gap-2 text-xs text-muted-foreground">
                                <AlertCircle className="h-4 w-4 shrink-0 text-blue-400 mt-0.5" />
                                Les secteurs sont dérivés du code NAF BODACC. La carte représente le volume par département de siège social.
                                Sources : BODACC (DILA), SIRENE (INSEE), modèle de valorisation Cimeo.
                            </p>
                        </div>
                    </details>
                )}

            </div>
        </AppSidebarLayout>
    );
}
