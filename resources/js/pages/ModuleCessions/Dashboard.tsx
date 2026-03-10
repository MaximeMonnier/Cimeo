import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { StatsCard } from '@/components/common/StatsCard';
import SourcesMethodologie from '@/components/module-cessions/SourcesMethodologie';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import {
    AlertCircle,
    ArrowUpRight,
    CheckCircle2,
    Clock,
    Database,
    FileSearch,
    Fingerprint,
    Gavel,
    Handshake,
    RefreshCw,
    Server,
    ShieldCheck,
    TrendingDown,
    Users,
    Wifi,
    XCircle,
} from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import {
    Bar,
    BarChart,
    CartesianGrid,
    Legend,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';

// =============================================================================
// Types
// =============================================================================

interface ScanJob {
    id: number;
    scan_year: number;
    type_annonce: 'bodacc_a' | 'bodacc_b_modif' | 'bodacc_b_rad';
    status: 'pending' | 'running' | 'done' | 'failed';
    last_page_processed: number;
    total_pages: number | null;
    total_records_found: number | null;
    started_at: string | null;
    completed_at: string | null;
    error_message: string | null;
    updated_at: string;
}

interface CessionsStats {
    total_detected: number;
    bodacc_total: number;
    cessions_fonds: number;
    cessions_judiciaires: number;
    cessions_amiables: number;
    modifications: number;
    radiations: number;
    rcs_changes: number;
    enriched_sirene: number;
    enriched_pct: number;
    enriched_inpi: number;
    enriched_inpi_pct: number;
}

interface MonthlyData {
    month: string;
    cessions_fonds: number;
    modifications: number;
    radiations: number;
}

// =============================================================================
// Composant — Badge statut job
// =============================================================================

const SCAN_TYPE_LABELS: Record<string, string> = {
    bodacc_a:       'BODACC A — Cessions / Ventes de fonds',
    bodacc_b_modif: 'BODACC B — Modifications de dirigeants',
    bodacc_b_rad:   'BODACC B — Radiations / Dissolutions',
};

function ScanStatusBadge({ status }: { status: ScanJob['status'] }) {
    const configs = {
        pending: { label: 'En attente', className: 'bg-gray-100 text-gray-600 border-gray-200' },
        running: { label: 'En cours',   className: 'bg-blue-100 text-blue-700 border-blue-200 animate-pulse' },
        done:    { label: 'Terminé',    className: 'bg-green-100 text-green-700 border-green-200' },
        failed:  { label: 'Échoué',     className: 'bg-red-100 text-red-700 border-red-200' },
    };
    const cfg = configs[status] ?? configs.pending;
    return (
        <span className={`inline-flex items-center rounded-full border px-2 py-0.5 text-xs font-medium ${cfg.className}`}>
            {cfg.label}
        </span>
    );
}

// =============================================================================
// Composant — Carte progression pour l'année sélectionnée
// =============================================================================

function ScanProgressCard({
    jobs,
    year,
    isRefreshing,
    onRefresh,
    lastRefreshed,
}: {
    jobs: ScanJob[];
    year: number;
    isRefreshing: boolean;
    onRefresh: () => void;
    lastRefreshed: Date;
}) {
    const yearJobs   = jobs.filter(j => j.scan_year === year);
    const hasRunning = yearJobs.some(j => j.status === 'running');

    // Calcule le % de chaque job de la même façon que l'affichage individuel
    const jobPcts = yearJobs.map(j =>
        j.total_pages && j.total_pages > 0
            ? Math.min(100, Math.round(j.last_page_processed / j.total_pages * 100))
            : (j.status === 'done' ? 100 : 0)
    );
    // Moyenne des % individuels — évite le bug quand total_pages est null sur un job "done"
    const overallPct   = yearJobs.length > 0
        ? Math.round(jobPcts.reduce((s, p) => s + p, 0) / yearJobs.length)
        : 0;
    const totalRecords = yearJobs.reduce((s, j) => s + (j.total_records_found ?? 0), 0);

    const allDone   = yearJobs.length > 0 && yearJobs.every(j => j.status === 'done');
    const hasFailed = yearJobs.some(j => j.status === 'failed');

    return (
        <Card>
            <CardHeader className="border-b pb-4">
                <div className="flex items-center justify-between flex-wrap gap-2">
                    <CardTitle className="flex items-center gap-2">
                        <FileSearch className="h-5 w-5 text-primary" />
                        Progression du scan BODACC {year}
                    </CardTitle>
                    <div className="flex items-center gap-3">
                        {hasRunning && (
                            <span className="flex items-center gap-1 text-xs text-blue-600">
                                <Clock className="h-3 w-3" />
                                Auto-refresh 30s
                            </span>
                        )}
                        <span className="text-xs text-muted-foreground">
                            Mis à jour {lastRefreshed.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit', second: '2-digit' })}
                        </span>
                        <button
                            onClick={onRefresh}
                            disabled={isRefreshing}
                            className="inline-flex items-center gap-1 rounded-md border px-2.5 py-1 text-xs font-medium hover:bg-muted disabled:opacity-50 transition-colors"
                        >
                            <RefreshCw className={`h-3 w-3 ${isRefreshing ? 'animate-spin' : ''}`} />
                            Rafraîchir
                        </button>
                    </div>
                </div>
            </CardHeader>
            <CardContent className="pt-4 space-y-5">
                {yearJobs.length === 0 ? (
                    <div className="flex flex-col items-center justify-center py-6 text-center text-muted-foreground">
                        <Database className="h-10 w-10 mb-2 opacity-30" />
                        <p className="text-sm">Aucun scan lancé pour {year}.</p>
                        <p className="text-xs mt-1">
                            Exécutez <code className="rounded bg-muted px-1 py-0.5 font-mono">php artisan bodacc:scan-year {year}</code>
                        </p>
                    </div>
                ) : (
                    <>
                        {/* Progression globale */}
                        <div>
                            <div className="flex items-center justify-between mb-1.5">
                                <span className="text-sm font-medium">Progression globale</span>
                                <span className="text-sm font-semibold tabular-nums">
                                    {overallPct}%
                                    {totalRecords > 0 && (
                                        <span className="ml-2 text-muted-foreground font-normal">
                                            ({totalRecords.toLocaleString('fr-FR')} annonces)
                                        </span>
                                    )}
                                </span>
                            </div>
                            <div className="h-3 rounded-full bg-muted overflow-hidden">
                                <div
                                    className={`h-full rounded-full transition-all duration-700 ${
                                        allDone    ? 'bg-green-500' :
                                        hasFailed  ? 'bg-red-400'   :
                                        hasRunning ? 'bg-blue-500'  : 'bg-primary'
                                    }`}
                                    style={{ width: `${overallPct}%` }}
                                />
                            </div>
                        </div>

                        <div className="border-t" />

                        {/* Par type */}
                        <div className="space-y-4">
                            {yearJobs.map(job => {
                                const pct = job.total_pages && job.total_pages > 0
                                    ? Math.min(100, Math.round(job.last_page_processed / job.total_pages * 100))
                                    : (job.status === 'done' ? 100 : 0);

                                return (
                                    <div key={job.id}>
                                        <div className="flex items-center justify-between mb-1 flex-wrap gap-1">
                                            <div className="flex items-center gap-2">
                                                <span className="text-sm text-muted-foreground">
                                                    {SCAN_TYPE_LABELS[job.type_annonce] ?? job.type_annonce}
                                                </span>
                                                <ScanStatusBadge status={job.status} />
                                            </div>
                                            <div className="flex items-center gap-3 text-xs text-muted-foreground tabular-nums">
                                                {job.total_pages != null && (
                                                    <span>p.{job.last_page_processed}/{job.total_pages}</span>
                                                )}
                                                {job.total_records_found != null && (
                                                    <span>{job.total_records_found.toLocaleString('fr-FR')} annonces</span>
                                                )}
                                                <span>{pct}%</span>
                                            </div>
                                        </div>
                                        <div className="h-2 rounded-full bg-muted overflow-hidden">
                                            <div
                                                className={`h-full rounded-full transition-all duration-500 ${
                                                    job.status === 'done'    ? 'bg-green-500' :
                                                    job.status === 'failed'  ? 'bg-red-400'   :
                                                    job.status === 'running' ? 'bg-blue-500'  : 'bg-muted-foreground/30'
                                                }`}
                                                style={{ width: `${pct}%` }}
                                            />
                                        </div>
                                        {job.status === 'failed' && job.error_message && (
                                            <p className="mt-1 text-xs text-red-600 flex items-center gap-1">
                                                <XCircle className="h-3 w-3 shrink-0" />
                                                {job.error_message}
                                            </p>
                                        )}
                                        {job.completed_at && (
                                            <p className="mt-0.5 text-xs text-muted-foreground">
                                                Terminé le {new Date(job.completed_at).toLocaleString('fr-FR')}
                                            </p>
                                        )}
                                    </div>
                                );
                            })}
                        </div>
                    </>
                )}
            </CardContent>
        </Card>
    );
}

// =============================================================================
// Composant — Sélecteur d'année
// =============================================================================

function YearSelector({
    selected,
    onChange,
    availableYears,
}: {
    selected: number;
    onChange: (year: number) => void;
    availableYears: number[];
}) {
    return (
        <div className="flex items-center gap-1 rounded-lg border bg-muted p-1">
            {availableYears.map(y => (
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
// Composant — Couverture sources
// =============================================================================

function SourceCoverageCards({ stats, year }: { stats: CessionsStats; year: number }) {
    return (
        <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
            {/* BODACC */}
            <Card>
                <CardContent className="pt-5">
                    <div className="flex items-start justify-between mb-3">
                        <div className="flex items-center gap-2">
                            <div className="rounded-full bg-green-100 p-2">
                                <Wifi className="h-4 w-4 text-green-600" />
                            </div>
                            <div>
                                <p className="font-semibold text-sm">BODACC</p>
                                <p className="text-xs text-muted-foreground">API DILA (officielle)</p>
                            </div>
                        </div>
                        <span className="inline-flex items-center gap-1 rounded-full border border-green-200 bg-green-50 px-2 py-0.5 text-xs font-medium text-green-700">
                            <CheckCircle2 className="h-3 w-3" />
                            Connecté
                        </span>
                    </div>
                    <p className="text-2xl font-bold tabular-nums">
                        {stats.bodacc_total.toLocaleString('fr-FR')}
                    </p>
                    <p className="text-xs text-muted-foreground mt-0.5">annonces indexées en {year}</p>
                    <div className="mt-3 flex flex-wrap gap-1">
                        <span className="rounded bg-muted px-1.5 py-0.5 text-xs">Cessions</span>
                        <span className="rounded bg-muted px-1.5 py-0.5 text-xs">Modifications</span>
                        <span className="rounded bg-muted px-1.5 py-0.5 text-xs">Radiations</span>
                    </div>
                </CardContent>
            </Card>

            {/* DataInfogreffe / RCS */}
            <Card>
                <CardContent className="pt-5">
                    <div className="flex items-start justify-between mb-3">
                        <div className="flex items-center gap-2">
                            <div className="rounded-full bg-orange-100 p-2">
                                <Server className="h-4 w-4 text-orange-600" />
                            </div>
                            <div>
                                <p className="font-semibold text-sm">DataInfogreffe</p>
                                <p className="text-xs text-muted-foreground">Import CSV manuel</p>
                            </div>
                        </div>
                        {year === 2025 ? (
                            <span className="inline-flex items-center gap-1 rounded-full border border-orange-200 bg-orange-50 px-2 py-0.5 text-xs font-medium text-orange-700">
                                <AlertCircle className="h-3 w-3" />
                                Manuel
                            </span>
                        ) : (
                            <span className="inline-flex items-center gap-1 rounded-full border border-gray-200 bg-gray-50 px-2 py-0.5 text-xs font-medium text-gray-500">
                                N/A
                            </span>
                        )}
                    </div>
                    <p className="text-2xl font-bold tabular-nums">
                        {stats.rcs_changes.toLocaleString('fr-FR')}
                    </p>
                    <p className="text-xs text-muted-foreground mt-0.5">changements RCS importés</p>
                    {year === 2025 && (
                        <div className="mt-3">
                            <a
                                href="/module-cessions/import"
                                className="inline-flex items-center gap-1 text-xs text-primary hover:underline"
                            >
                                Importer un nouveau fichier CSV
                                <ArrowUpRight className="h-3 w-3" />
                            </a>
                        </div>
                    )}
                </CardContent>
            </Card>

            {/* SIRENE / INSEE */}
            <Card>
                <CardContent className="pt-5">
                    <div className="flex items-start justify-between mb-3">
                        <div className="flex items-center gap-2">
                            <div className="rounded-full bg-green-100 p-2">
                                <ShieldCheck className="h-4 w-4 text-green-600" />
                            </div>
                            <div>
                                <p className="font-semibold text-sm">SIRENE</p>
                                <p className="text-xs text-muted-foreground">API INSEE</p>
                            </div>
                        </div>
                        <span className="inline-flex items-center gap-1 rounded-full border border-green-200 bg-green-50 px-2 py-0.5 text-xs font-medium text-green-700">
                            <CheckCircle2 className="h-3 w-3" />
                            Connecté
                        </span>
                    </div>
                    <p className="text-2xl font-bold tabular-nums">
                        {stats.enriched_sirene.toLocaleString('fr-FR')}
                    </p>
                    <p className="text-xs text-muted-foreground mt-0.5">
                        annonces enrichies ({stats.enriched_pct}%)
                    </p>
                    <div className="mt-3">
                        <div className="h-1.5 rounded-full bg-muted overflow-hidden">
                            <div
                                className="h-full bg-green-500 rounded-full transition-all duration-700"
                                style={{ width: `${stats.enriched_pct}%` }}
                            />
                        </div>
                    </div>
                </CardContent>
            </Card>

            {/* INPI / RNE */}
            <Card>
                <CardContent className="pt-5">
                    <div className="flex items-start justify-between mb-3">
                        <div className="flex items-center gap-2">
                            <div className="rounded-full bg-purple-100 p-2">
                                <Fingerprint className="h-4 w-4 text-purple-600" />
                            </div>
                            <div>
                                <p className="font-semibold text-sm">INPI / RNE</p>
                                <p className="text-xs text-muted-foreground">Registre National Entreprises</p>
                            </div>
                        </div>
                        <span className="inline-flex items-center gap-1 rounded-full border border-purple-200 bg-purple-50 px-2 py-0.5 text-xs font-medium text-purple-700">
                            <CheckCircle2 className="h-3 w-3" />
                            Connecté
                        </span>
                    </div>
                    <p className="text-2xl font-bold tabular-nums">
                        {(stats.enriched_inpi ?? 0).toLocaleString('fr-FR')}
                    </p>
                    <p className="text-xs text-muted-foreground mt-0.5">
                        annonces enrichies ({stats.enriched_inpi_pct ?? 0}%)
                    </p>
                    <div className="mt-3">
                        <div className="h-1.5 rounded-full bg-muted overflow-hidden">
                            <div
                                className="h-full bg-purple-500 rounded-full transition-all duration-700"
                                style={{ width: `${stats.enriched_inpi_pct ?? 0}%` }}
                            />
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>
    );
}

// =============================================================================
// Composant — Graphique mensuel (BarChart groupé recharts)
// =============================================================================

function MonthlyBarChart({ data, year }: { data: MonthlyData[]; year: number }) {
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
                    <TrendingDown className="h-5 w-5" />
                    Répartition mensuelle {year}
                </CardTitle>
                <p className="text-sm text-muted-foreground">
                    Annonces BODACC par type sur les 12 mois de {year}
                </p>
            </CardHeader>
            <CardContent>
                <ResponsiveContainer width="100%" height={320}>
                    <BarChart
                        data={data}
                        margin={{ top: 5, right: 20, left: 0, bottom: 5 }}
                        barCategoryGap="25%"
                        barGap={2}
                    >
                        <CartesianGrid strokeDasharray="3 3" vertical={false} />
                        <XAxis
                            dataKey="month"
                            style={{ fontSize: '12px' }}
                            tickLine={false}
                            axisLine={false}
                        />
                        <YAxis
                            style={{ fontSize: '12px' }}
                            tickLine={false}
                            axisLine={false}
                            allowDecimals={false}
                        />
                        <Tooltip
                            contentStyle={tooltipStyle}
                            formatter={(value: number, name: string) => {
                                const labels: Record<string, string> = {
                                    cessions_fonds: 'Cessions',
                                    modifications:  'Modifications',
                                    radiations:     'Radiations',
                                };
                                return [value.toLocaleString('fr-FR'), labels[name] ?? name];
                            }}
                        />
                        <Legend
                            formatter={(value) => {
                                const labels: Record<string, string> = {
                                    cessions_fonds: 'Cessions de fonds',
                                    modifications:  'Modifications',
                                    radiations:     'Radiations',
                                };
                                return labels[value] ?? value;
                            }}
                        />
                        <Bar dataKey="cessions_fonds" name="cessions_fonds" fill="hsl(221 83% 53%)"  radius={[4, 4, 0, 0]} />
                        <Bar dataKey="modifications"  name="modifications"  fill="hsl(48 96% 53%)"   radius={[4, 4, 0, 0]} />
                        <Bar dataKey="radiations"     name="radiations"     fill="hsl(0 84% 60%)"    radius={[4, 4, 0, 0]} />
                    </BarChart>
                </ResponsiveContainer>
            </CardContent>
        </Card>
    );
}

// =============================================================================
// Page principale
// =============================================================================

const AVAILABLE_YEARS = [2025, 2024];

export default function ModuleCessionsDashboard() {
    const [selectedYear,  setSelectedYear]  = useState<number>(2025);
    const [scanJobs,      setScanJobs]      = useState<ScanJob[]>([]);
    const [stats,         setStats]         = useState<CessionsStats | null>(null);
    const [monthlyData,   setMonthlyData]   = useState<MonthlyData[]>([]);
    const [loading,       setLoading]       = useState(true);
    const [statsLoading,  setStatsLoading]  = useState(false);
    const [isRefreshing,  setIsRefreshing]  = useState(false);
    const [lastRefreshed, setLastRefreshed] = useState(new Date());

    // Chargement des scan-jobs (toutes années, indépendant de l'année sélectionnée)
    const fetchJobs = useCallback(async (silent = false) => {
        if (!silent) setIsRefreshing(true);
        try {
            const res = await fetch('/api/module-cessions/scan-jobs');
            if (res.ok) setScanJobs(await res.json());
            setLastRefreshed(new Date());
        } catch (err) {
            console.error('Erreur chargement scan-jobs:', err);
        } finally {
            setIsRefreshing(false);
        }
    }, []);

    // Chargement des stats + mensuel selon l'année
    const fetchYearData = useCallback(async (year: number) => {
        setStatsLoading(true);
        try {
            const [statsRes, monthlyRes] = await Promise.all([
                fetch(`/api/module-cessions/stats?year=${year}`),
                fetch(`/api/module-cessions/stats/monthly?year=${year}`),
            ]);
            if (statsRes.ok)   setStats(await statsRes.json());
            if (monthlyRes.ok) setMonthlyData(await monthlyRes.json());
        } catch (err) {
            console.error('Erreur chargement stats cessions:', err);
        } finally {
            setStatsLoading(false);
        }
    }, []);

    // Chargement initial : jobs + données année par défaut en parallèle
    useEffect(() => {
        Promise.all([
            fetchJobs(),
            fetchYearData(selectedYear),
        ]).finally(() => setLoading(false));
    }, []);

    // Rechargement des stats quand l'année change
    useEffect(() => {
        if (!loading) fetchYearData(selectedYear);
    }, [selectedYear]);

    // Auto-refresh 30s si un job est running
    useEffect(() => {
        const hasRunning = scanJobs.some(j => j.status === 'running');
        if (!hasRunning) return;
        const timer = setInterval(() => fetchJobs(true), 30_000);
        return () => clearInterval(timer);
    }, [scanJobs, fetchJobs]);

    if (loading) {
        return (
            <AppSidebarLayout>
                <div className="flex h-96 items-center justify-center">
                    <div className="text-center">
                        <div className="mx-auto mb-4 h-12 w-12 animate-spin rounded-full border-b-2 border-primary" />
                        <p className="text-muted-foreground">Chargement du module...</p>
                    </div>
                </div>
            </AppSidebarLayout>
        );
    }

    return (
        <AppSidebarLayout>
            <div className="space-y-6">
                {/* En-tête + sélecteur d'année */}
                <div className="flex items-start justify-between flex-wrap gap-4">
                    <div>
                        <h1 className="text-3xl font-bold mb-1">Détection Cessions</h1>
                        <p className="text-muted-foreground">
                            Scan BODACC A (cessions de fonds) et BODACC B (modifications, radiations) — import RCS DataInfogreffe
                        </p>
                    </div>
                    <YearSelector
                        selected={selectedYear}
                        onChange={setSelectedYear}
                        availableYears={AVAILABLE_YEARS}
                    />
                </div>

                {/* Composant 1 — Progression scan */}
                <ScanProgressCard
                    jobs={scanJobs}
                    year={selectedYear}
                    isRefreshing={isRefreshing}
                    onRefresh={() => fetchJobs()}
                    lastRefreshed={lastRefreshed}
                />

                {/* Indicateur de chargement des stats par année */}
                {statsLoading && (
                    <div className="flex items-center gap-2 text-sm text-muted-foreground">
                        <div className="h-4 w-4 animate-spin rounded-full border-b-2 border-primary" />
                        Chargement des données {selectedYear}...
                    </div>
                )}

                {/* Composant 2 — Couverture sources */}
                {stats && !statsLoading && (
                    <SourceCoverageCards stats={stats} year={selectedYear} />
                )}

                {/* Composant 3 — KPIs */}
                {stats && !statsLoading && (
                    <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                        <StatsCard
                            title={`Total détectées ${selectedYear}`}
                            value={stats.total_detected.toLocaleString('fr-FR')}
                            icon={Database}
                            variant="default"
                        />
                        <StatsCard
                            title="Cessions de fonds"
                            value={stats.cessions_fonds.toLocaleString('fr-FR')}
                            icon={TrendingDown}
                            variant="info"
                        />
                        <StatsCard
                            title="Modifications dirigeants"
                            value={stats.modifications.toLocaleString('fr-FR')}
                            icon={Users}
                            variant="warning"
                        />
                        <StatsCard
                            title="Radiations"
                            value={stats.radiations.toLocaleString('fr-FR')}
                            icon={XCircle}
                            variant="destructive"
                        />

                        {/* Distinction judiciaires / amiables — après `php artisan cessions:classify` */}
                        <div className="md:col-span-2 lg:col-span-4">
                            <div className="flex items-center gap-2 mb-3">
                                <h3 className="text-sm font-semibold">Qualification des cessions de fonds</h3>
                                <span className="rounded-full bg-muted px-2 py-0.5 text-xs text-muted-foreground">
                                    Basée sur les mots-clés du texte BODACC
                                </span>
                            </div>
                            <div className="grid gap-4 md:grid-cols-2">
                                <Card>
                                    <CardContent className="pt-5">
                                        <div className="flex items-start gap-3">
                                            <div className="rounded-full bg-red-100 p-2 shrink-0">
                                                <Gavel className="h-4 w-4 text-red-600" />
                                            </div>
                                            <div className="flex-1 min-w-0">
                                                <p className="font-semibold text-sm">Cessions judiciaires</p>
                                                <p className="text-2xl font-bold tabular-nums mt-1">
                                                    {(stats.cessions_judiciaires ?? 0).toLocaleString('fr-FR')}
                                                </p>
                                                <p className="text-xs text-muted-foreground mt-0.5">
                                                    Plans de cession après procédure collective
                                                </p>
                                                <p className="text-xs text-muted-foreground mt-1 italic">
                                                    Mots-clés : plan de cession, liquidateur, administrateur judiciaire…
                                                </p>
                                            </div>
                                            {stats.cessions_fonds > 0 && (
                                                <span className="text-lg font-bold tabular-nums text-red-600 shrink-0">
                                                    {Math.round((stats.cessions_judiciaires ?? 0) / stats.cessions_fonds * 100)}%
                                                </span>
                                            )}
                                        </div>
                                    </CardContent>
                                </Card>
                                <Card>
                                    <CardContent className="pt-5">
                                        <div className="flex items-start gap-3">
                                            <div className="rounded-full bg-green-100 p-2 shrink-0">
                                                <Handshake className="h-4 w-4 text-green-600" />
                                            </div>
                                            <div className="flex-1 min-w-0">
                                                <p className="font-semibold text-sm">Cessions amiables</p>
                                                <p className="text-2xl font-bold tabular-nums mt-1">
                                                    {(stats.cessions_amiables ?? 0).toLocaleString('fr-FR')}
                                                </p>
                                                <p className="text-xs text-muted-foreground mt-0.5">
                                                    Transactions entre parties sans intervention judiciaire
                                                </p>
                                                <p className="text-xs text-muted-foreground mt-1 italic">
                                                    Aucun mot-clé judiciaire détecté dans l'annonce
                                                </p>
                                            </div>
                                            {stats.cessions_fonds > 0 && (
                                                <span className="text-lg font-bold tabular-nums text-green-600 shrink-0">
                                                    {Math.round((stats.cessions_amiables ?? 0) / stats.cessions_fonds * 100)}%
                                                </span>
                                            )}
                                        </div>
                                    </CardContent>
                                </Card>
                            </div>
                            {(stats.cessions_judiciaires === 0 && stats.cessions_amiables === 0) && (
                                <p className="mt-2 text-xs text-muted-foreground">
                                    Lancez <code className="rounded bg-muted px-1 py-0.5 font-mono">php artisan cessions:classify</code> pour qualifier les cessions.
                                </p>
                            )}
                        </div>
                        <StatsCard
                            title="Changements RCS"
                            value={stats.rcs_changes.toLocaleString('fr-FR')}
                            icon={Server}
                            variant="default"
                        />
                        <StatsCard
                            title="Enrichis SIRENE"
                            value={stats.enriched_sirene.toLocaleString('fr-FR')}
                            icon={ShieldCheck}
                            variant="success"
                        />
                        <StatsCard
                            title="Taux enrichissement"
                            value={`${stats.enriched_pct}%`}
                            icon={CheckCircle2}
                            variant="success"
                        />
                        <StatsCard
                            title="Non enrichis"
                            value={(stats.bodacc_total - stats.enriched_sirene).toLocaleString('fr-FR')}
                            icon={AlertCircle}
                            variant="warning"
                        />
                        <StatsCard
                            title="Enrichis INPI"
                            value={(stats.enriched_inpi ?? 0).toLocaleString('fr-FR')}
                            icon={Fingerprint}
                            variant="info"
                        />
                        <StatsCard
                            title="Couverture INPI"
                            value={`${stats.enriched_inpi_pct ?? 0}%`}
                            icon={CheckCircle2}
                            variant="info"
                        />
                    </div>
                )}

                {/* Composant 4 — Graphique mensuel */}
                {!statsLoading && (
                    <MonthlyBarChart data={monthlyData} year={selectedYear} />
                )}

                {/* Sources & Méthodologie */}
                <SourcesMethodologie />
            </div>
        </AppSidebarLayout>
    );
}
