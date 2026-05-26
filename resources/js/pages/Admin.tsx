import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import {
    AlertCircle,
    AlertTriangle,
    CheckCircle2,
    Clock,
    Database,
    ExternalLink,
    Key,
    Layers,
    RefreshCw,
    Server,
    Shield,
    Terminal,
    XCircle,
    Zap,
} from 'lucide-react';
import { useEffect, useState } from 'react';

// =============================================================================
// Types
// =============================================================================

interface EnvStatus {
    [key: string]: boolean;
}

interface LastCall {
    status: 'success' | 'error' | 'warning';
    records_added: number | null;
    records_updated: number | null;
    error_message: string | null;
    duration_ms: number | null;
    at: string | null;
}

interface ServiceCoverage {
    label: string;
    value: number;
    total: number;
}

interface Service {
    key: string;
    name: string;
    description: string;
    env_keys: EnvStatus;
    configured: boolean;
    free: boolean;
    cost?: string;
    rate_limit: string;
    base_url: string | null;
    base_label?: string;
    note: string | null;
    coverage: ServiceCoverage | null;
    last_call: LastCall | null;
}

interface ScanJob {
    id: number;
    scan_year: number;
    type_annonce: string;
    status: 'pending' | 'running' | 'done' | 'failed';
    last_page_processed: number | null;
    total_pages: number | null;
    total_records_found: number | null;
    started_at: string | null;
    completed_at: string | null;
    error_message: string | null;
    updated_at: string | null;
}

interface ScanHistory {
    id: number;
    days_scanned: number;
    sirens_detected: number;
    companies_synced: number;
    targets_identified: number;
    errors: number;
    status: string;
    error_message: string | null;
    started_at: string | null;
    completed_at: string | null;
}

interface EnrichmentError {
    source_type: string;
    error_message: string;
    duration_ms: number | null;
    created_at: string | null;
}

interface DbStat {
    table: string;
    label: string;
    count: number;
}

interface SystemInfo {
    php_version: string;
    laravel_version: string;
    app_env: string;
    app_debug: boolean;
    queue_driver: string;
    cache_driver: string;
    db_driver: string;
    timezone: string;
    bodacc_max_records: number;
}

interface Cron {
    name: string;
    schedule: string;
    command: string;
    description: string;
}

interface CoverageItem {
    label: string;
    value: number;
    total: number;
    color: 'blue' | 'cyan' | 'indigo' | 'green' | 'emerald' | 'purple';
}

interface CoverageGroup {
    total: number;
    items: CoverageItem[];
}

interface AdminStatus {
    services: Service[];
    recent_errors: EnrichmentError[];
    scan_jobs: ScanJob[];
    scan_history: ScanHistory[];
    db_stats: DbStat[];
    coverage: {
        module_reprise: CoverageGroup;
        module_cessions: CoverageGroup;
        module_vendeur?: CoverageGroup;
    };
    system: SystemInfo;
    crons: Cron[];
}

// =============================================================================
// Helpers
// =============================================================================

const SCAN_TYPE_LABELS: Record<string, string> = {
    bodacc_a: 'BODACC A — Cessions',
    bodacc_b_modif: 'BODACC B — Modifications',
    bodacc_b_rad: 'BODACC B — Radiations',
};

function fmt(n: number): string {
    return n.toLocaleString('fr-FR');
}

function formatDate(iso: string | null): string {
    if (!iso) return '—';
    return new Date(iso).toLocaleString('fr-FR', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

function formatDuration(ms: number | null): string {
    if (ms === null) return '—';
    if (ms < 1000) return `${ms} ms`;
    return `${(ms / 1000).toFixed(1)} s`;
}

function StatusDot({ ok, size = 'sm' }: { ok: boolean; size?: 'sm' | 'md' }) {
    const s = size === 'md' ? 'h-3 w-3' : 'h-2 w-2';
    return (
        <span
            className={`inline-block shrink-0 rounded-full ${s} ${ok ? 'bg-green-500' : 'bg-red-500'}`}
        />
    );
}

function ScanStatusBadge({ status }: { status: ScanJob['status'] }) {
    const cfg = {
        pending: { cls: 'bg-gray-100 text-gray-700', label: 'En attente' },
        running: { cls: 'bg-blue-100 text-blue-700', label: 'En cours…' },
        done: { cls: 'bg-green-100 text-green-700', label: 'Terminé' },
        failed: { cls: 'bg-red-100 text-red-700', label: 'Erreur' },
    }[status] ?? { cls: 'bg-gray-100 text-gray-600', label: status };

    return (
        <span
            className={`rounded-full px-2 py-0.5 text-[10px] font-semibold ${cfg.cls}`}
        >
            {cfg.label}
        </span>
    );
}

function ScanProgress({ job }: { job: ScanJob }) {
    if (!job.total_pages || job.total_pages === 0) return null;
    const pct = Math.min(
        100,
        Math.round(((job.last_page_processed ?? 0) / job.total_pages) * 100),
    );
    return (
        <div className="mt-1 flex items-center gap-2">
            <div className="h-1.5 flex-1 overflow-hidden rounded-full bg-muted">
                <div
                    className={`h-full rounded-full transition-all ${job.status === 'done' ? 'bg-green-500' : job.status === 'failed' ? 'bg-red-500' : 'bg-blue-500'}`}
                    style={{ width: `${pct}%` }}
                />
            </div>
            <span className="w-10 text-right text-[10px] text-muted-foreground tabular-nums">
                {pct}%
            </span>
        </div>
    );
}

// =============================================================================
// Page
// =============================================================================

export default function Admin() {
    const [data, setData] = useState<AdminStatus | null>(null);
    const [loading, setLoading] = useState(true);
    const [loadedAt, setLoadedAt] = useState<Date | null>(null);

    const fetchStatus = () => {
        setLoading(true);
        fetch('/api/admin/status')
            .then((r) => (r.ok ? r.json() : null))
            .then((d) => {
                setData(d);
                setLoadedAt(new Date());
            })
            .finally(() => setLoading(false));
    };

    useEffect(() => {
        fetchStatus();
    }, []);

    return (
        <AppSidebarLayout title="Administration">
            <div className="space-y-6">
                {/* ── En-tête ── */}
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <div className="mb-1 flex items-center gap-2">
                            <Shield className="h-5 w-5 text-primary" />
                            <h1 className="text-2xl font-bold">
                                Administration
                            </h1>
                            <span className="rounded-full bg-orange-100 px-2 py-0.5 text-[10px] font-semibold text-orange-700">
                                Vue dev
                            </span>
                        </div>
                        <p className="text-sm text-muted-foreground">
                            État des services, scans, enrichissements et
                            infrastructure de la plateforme.
                        </p>
                    </div>
                    <button
                        onClick={fetchStatus}
                        disabled={loading}
                        className="inline-flex items-center gap-2 rounded-lg border px-3 py-2 text-sm font-medium text-muted-foreground transition-colors hover:bg-muted disabled:opacity-50"
                    >
                        <RefreshCw
                            className={`h-4 w-4 ${loading ? 'animate-spin' : ''}`}
                        />
                        {loadedAt
                            ? `Mis à jour ${loadedAt.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })}`
                            : 'Actualiser'}
                    </button>
                </div>

                {loading && !data && (
                    <div className="flex h-64 items-center justify-center">
                        <div className="text-center">
                            <div className="mx-auto mb-3 h-8 w-8 animate-spin rounded-full border-b-2 border-primary" />
                            <p className="text-sm text-muted-foreground">
                                Chargement…
                            </p>
                        </div>
                    </div>
                )}

                {data && (
                    <>
                        {/* ══════════════════════════════════════════════════════
                            SECTION 1 — Infos système
                        ══════════════════════════════════════════════════════ */}
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Server className="h-4 w-4 text-primary" />
                                    Système
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                                    {[
                                        {
                                            label: 'PHP',
                                            value: data.system.php_version,
                                        },
                                        {
                                            label: 'Laravel',
                                            value: data.system.laravel_version,
                                        },
                                        {
                                            label: 'Environnement',
                                            value: data.system.app_env,
                                            highlight:
                                                data.system.app_env ===
                                                'production',
                                        },
                                        {
                                            label: 'Debug',
                                            value: data.system.app_debug
                                                ? 'Activé ⚠'
                                                : 'Désactivé',
                                            warn: data.system.app_debug,
                                        },
                                        {
                                            label: 'Queue driver',
                                            value: data.system.queue_driver,
                                        },
                                        {
                                            label: 'Cache driver',
                                            value: data.system.cache_driver,
                                        },
                                        {
                                            label: 'Base de données',
                                            value: data.system.db_driver,
                                        },
                                        {
                                            label: 'Timezone',
                                            value: data.system.timezone,
                                        },
                                        {
                                            label: 'BODACC max records',
                                            value: fmt(
                                                data.system.bodacc_max_records,
                                            ),
                                        },
                                    ].map((item) => (
                                        <div
                                            key={item.label}
                                            className="rounded-lg border bg-muted/30 px-3 py-2.5"
                                        >
                                            <p className="mb-0.5 text-[10px] tracking-wide text-muted-foreground uppercase">
                                                {item.label}
                                            </p>
                                            <p
                                                className={`font-mono text-sm font-semibold ${item.warn ? 'text-orange-600' : item.highlight ? 'text-blue-600' : ''}`}
                                            >
                                                {item.value}
                                            </p>
                                        </div>
                                    ))}
                                </div>
                            </CardContent>
                        </Card>

                        {/* ══════════════════════════════════════════════════════
                            SECTION 2 — Services connectés
                        ══════════════════════════════════════════════════════ */}
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Zap className="h-4 w-4 text-primary" />
                                    Services externes connectés
                                    <span className="ml-1 text-xs font-normal text-muted-foreground">
                                        {
                                            data.services.filter(
                                                (s) => s.configured,
                                            ).length
                                        }
                                        /{data.services.length} configurés
                                    </span>
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {data.services.map((svc) => (
                                    <div
                                        key={svc.key}
                                        className={`rounded-lg border p-4 ${svc.configured ? '' : 'border-orange-200 bg-orange-50/30'}`}
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                            <div className="flex min-w-0 items-center gap-2.5">
                                                <StatusDot
                                                    ok={svc.configured}
                                                    size="md"
                                                />
                                                <div>
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <span className="text-sm font-semibold">
                                                            {svc.name}
                                                        </span>
                                                        {!svc.free && (
                                                            <span className="rounded-full bg-amber-100 px-1.5 py-0.5 text-[9px] font-semibold text-amber-700">
                                                                {svc.cost}
                                                            </span>
                                                        )}
                                                        {svc.configured && (
                                                            <span className="rounded-full bg-green-100 px-1.5 py-0.5 text-[9px] font-semibold text-green-700">
                                                                Configuré
                                                            </span>
                                                        )}
                                                        {!svc.configured && (
                                                            <span className="rounded-full bg-orange-100 px-1.5 py-0.5 text-[9px] font-semibold text-orange-700">
                                                                Clé manquante
                                                            </span>
                                                        )}
                                                    </div>
                                                    <p className="mt-0.5 text-xs text-muted-foreground">
                                                        {svc.description}
                                                    </p>
                                                </div>
                                            </div>

                                            {svc.base_url ? (
                                                <a
                                                    href={svc.base_url}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    className="inline-flex shrink-0 items-center gap-1 text-[10px] text-muted-foreground hover:text-foreground"
                                                >
                                                    <ExternalLink className="h-3 w-3" />
                                                    {svc.base_url.replace(
                                                        'https://',
                                                        '',
                                                    )}
                                                </a>
                                            ) : svc.base_label ? (
                                                <span className="inline-flex shrink-0 items-center gap-1 text-[10px] text-muted-foreground">
                                                    <ExternalLink className="h-3 w-3" />
                                                    {svc.base_label}
                                                </span>
                                            ) : null}
                                        </div>

                                        <div className="mt-3 flex flex-wrap gap-4 text-xs">
                                            {/* Clés env */}
                                            {Object.keys(svc.env_keys).length >
                                                0 && (
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    <Key className="h-3 w-3 text-muted-foreground" />
                                                    {Object.entries(
                                                        svc.env_keys,
                                                    ).map(([k, ok]) => (
                                                        <span
                                                            key={k}
                                                            className={`rounded px-1.5 py-0.5 font-mono text-[10px] ${ok ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'}`}
                                                        >
                                                            {ok ? '✓' : '✗'} {k}
                                                        </span>
                                                    ))}
                                                </div>
                                            )}
                                            {Object.keys(svc.env_keys)
                                                .length === 0 && (
                                                <span className="flex items-center gap-1 text-muted-foreground">
                                                    <Key className="h-3 w-3" />
                                                    API publique — aucune clé
                                                    requise
                                                </span>
                                            )}

                                            {/* Rate limit */}
                                            <span className="flex items-center gap-1 text-muted-foreground">
                                                <Clock className="h-3 w-3" />
                                                {svc.rate_limit}
                                            </span>

                                            {/* Dernier appel */}
                                            {svc.last_call ? (
                                                <span
                                                    className={`flex items-center gap-1 ${svc.last_call.status === 'error' ? 'text-red-600' : 'text-muted-foreground'}`}
                                                >
                                                    {svc.last_call.status ===
                                                    'error' ? (
                                                        <XCircle className="h-3 w-3" />
                                                    ) : (
                                                        <CheckCircle2 className="h-3 w-3 text-green-600" />
                                                    )}
                                                    Dernier appel :{' '}
                                                    {formatDate(
                                                        svc.last_call.at,
                                                    )}
                                                    {svc.last_call
                                                        .duration_ms !== null &&
                                                        ` (${formatDuration(svc.last_call.duration_ms)})`}
                                                    {svc.last_call
                                                        .records_added !==
                                                        null &&
                                                        ` · +${fmt(svc.last_call.records_added)} ajoutés`}
                                                </span>
                                            ) : (
                                                <span className="flex items-center gap-1 text-muted-foreground italic">
                                                    <Clock className="h-3 w-3" />
                                                    Jamais appelé
                                                </span>
                                            )}
                                        </div>

                                        {/* Note contextuelle (sandbox, données locales, etc.) */}
                                        {svc.note && (
                                            <div className="mt-2 flex items-start gap-1.5 rounded border border-amber-200 bg-amber-50 px-2.5 py-1.5 text-[10px] text-amber-800">
                                                <AlertTriangle className="mt-0.5 h-3 w-3 shrink-0" />
                                                {svc.note}
                                            </div>
                                        )}

                                        {/* Message d'erreur du dernier appel */}
                                        {svc.last_call?.status === 'error' &&
                                            svc.last_call.error_message && (
                                                <div className="mt-2 rounded border border-red-200 bg-red-50 px-2.5 py-1.5 font-mono text-[10px] text-red-700">
                                                    {
                                                        svc.last_call
                                                            .error_message
                                                    }
                                                </div>
                                            )}
                                    </div>
                                ))}
                            </CardContent>
                        </Card>

                        {/* ══════════════════════════════════════════════════════
                            SECTION 3 — Scans BODACC (jobs)
                        ══════════════════════════════════════════════════════ */}
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Layers className="h-4 w-4 text-primary" />
                                    Jobs de scan BODACC
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                {data.scan_jobs.length === 0 ? (
                                    <p className="text-sm text-muted-foreground italic">
                                        Aucun job enregistré.
                                    </p>
                                ) : (
                                    <div className="space-y-2">
                                        {data.scan_jobs.map((job) => (
                                            <div
                                                key={job.id}
                                                className="rounded-lg border px-4 py-3"
                                            >
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <div className="flex items-center gap-2.5">
                                                        <span className="rounded bg-muted px-2 py-0.5 text-xs font-bold tabular-nums">
                                                            {job.scan_year}
                                                        </span>
                                                        <span className="text-sm font-medium">
                                                            {SCAN_TYPE_LABELS[
                                                                job.type_annonce
                                                            ] ??
                                                                job.type_annonce}
                                                        </span>
                                                        <ScanStatusBadge
                                                            status={job.status}
                                                        />
                                                    </div>
                                                    <div className="flex flex-wrap items-center gap-4 text-xs text-muted-foreground">
                                                        {job.total_records_found !==
                                                            null && (
                                                            <span>
                                                                {fmt(
                                                                    job.total_records_found,
                                                                )}{' '}
                                                                annonces
                                                            </span>
                                                        )}
                                                        {job.total_pages !==
                                                            null && (
                                                            <span>
                                                                p.{' '}
                                                                {job.last_page_processed ??
                                                                    0}
                                                                /
                                                                {
                                                                    job.total_pages
                                                                }
                                                            </span>
                                                        )}
                                                        <span>
                                                            {formatDate(
                                                                job.completed_at ??
                                                                    job.updated_at,
                                                            )}
                                                        </span>
                                                    </div>
                                                </div>
                                                <ScanProgress job={job} />
                                                {job.error_message && (
                                                    <div className="mt-2 rounded border border-red-200 bg-red-50 px-2.5 py-1.5 font-mono text-[10px] text-red-700">
                                                        {job.error_message}
                                                    </div>
                                                )}
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        {/* ══════════════════════════════════════════════════════
                            SECTION 4 — Historique scans Module Reprise
                        ══════════════════════════════════════════════════════ */}
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <RefreshCw className="h-4 w-4 text-primary" />
                                    Derniers scans BODACC — Module Reprise
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                {data.scan_history.length === 0 ? (
                                    <p className="text-sm text-muted-foreground italic">
                                        Aucun scan enregistré.
                                    </p>
                                ) : (
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-sm">
                                            <thead>
                                                <tr className="border-b text-left text-xs text-muted-foreground">
                                                    <th className="py-2 pr-4 font-medium">
                                                        Date
                                                    </th>
                                                    <th className="py-2 pr-4 font-medium">
                                                        Statut
                                                    </th>
                                                    <th className="py-2 pr-4 text-right font-medium">
                                                        SIRENs
                                                    </th>
                                                    <th className="py-2 pr-4 text-right font-medium">
                                                        Synchro
                                                    </th>
                                                    <th className="py-2 pr-4 text-right font-medium">
                                                        Cibles
                                                    </th>
                                                    <th className="py-2 pr-4 text-right font-medium">
                                                        Erreurs
                                                    </th>
                                                    <th className="py-2 text-right font-medium">
                                                        Jours
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {data.scan_history.map((h) => (
                                                    <tr
                                                        key={h.id}
                                                        className="border-b last:border-0 hover:bg-muted/30"
                                                    >
                                                        <td className="py-2 pr-4 text-xs text-muted-foreground">
                                                            {formatDate(
                                                                h.started_at,
                                                            )}
                                                        </td>
                                                        <td className="py-2 pr-4">
                                                            <span
                                                                className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-semibold ${
                                                                    h.status ===
                                                                    'success'
                                                                        ? 'bg-green-100 text-green-700'
                                                                        : 'bg-red-100 text-red-700'
                                                                }`}
                                                            >
                                                                {h.status ===
                                                                'success' ? (
                                                                    <CheckCircle2 className="h-2.5 w-2.5" />
                                                                ) : (
                                                                    <XCircle className="h-2.5 w-2.5" />
                                                                )}
                                                                {h.status}
                                                            </span>
                                                        </td>
                                                        <td className="py-2 pr-4 text-right tabular-nums">
                                                            {fmt(
                                                                h.sirens_detected,
                                                            )}
                                                        </td>
                                                        <td className="py-2 pr-4 text-right tabular-nums">
                                                            {fmt(
                                                                h.companies_synced,
                                                            )}
                                                        </td>
                                                        <td className="py-2 pr-4 text-right tabular-nums">
                                                            {fmt(
                                                                h.targets_identified,
                                                            )}
                                                        </td>
                                                        <td className="py-2 pr-4 text-right tabular-nums">
                                                            <span
                                                                className={
                                                                    h.errors > 0
                                                                        ? 'font-semibold text-red-600'
                                                                        : 'text-muted-foreground'
                                                                }
                                                            >
                                                                {h.errors}
                                                            </span>
                                                        </td>
                                                        <td className="py-2 text-right text-muted-foreground tabular-nums">
                                                            {h.days_scanned}j
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        {/* ══════════════════════════════════════════════════════
                            SECTION 5 — Erreurs récentes d'enrichissement
                        ══════════════════════════════════════════════════════ */}
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <AlertCircle className="h-4 w-4 text-primary" />
                                    Erreurs récentes — Enrichissement
                                    {data.recent_errors.length > 0 && (
                                        <span className="ml-1 rounded-full bg-red-100 px-2 py-0.5 text-[10px] font-semibold text-red-700">
                                            {data.recent_errors.length}
                                        </span>
                                    )}
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                {data.recent_errors.length === 0 ? (
                                    <div className="flex items-center gap-2 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700">
                                        <CheckCircle2 className="h-4 w-4" />
                                        Aucune erreur d'enrichissement récente.
                                    </div>
                                ) : (
                                    <div className="space-y-2">
                                        {data.recent_errors.map((err, i) => (
                                            <div
                                                key={i}
                                                className="rounded-lg border border-red-200 bg-red-50/50 px-4 py-3"
                                            >
                                                <div className="mb-1 flex flex-wrap items-center justify-between gap-2">
                                                    <div className="flex items-center gap-2">
                                                        <AlertTriangle className="h-3.5 w-3.5 shrink-0 text-red-500" />
                                                        <span className="rounded bg-red-100 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-red-700">
                                                            {err.source_type}
                                                        </span>
                                                        {err.duration_ms !==
                                                            null && (
                                                            <span className="text-[10px] text-muted-foreground">
                                                                {formatDuration(
                                                                    err.duration_ms,
                                                                )}
                                                            </span>
                                                        )}
                                                    </div>
                                                    <span className="text-[10px] text-muted-foreground">
                                                        {formatDate(
                                                            err.created_at,
                                                        )}
                                                    </span>
                                                </div>
                                                <p className="font-mono text-xs leading-relaxed text-red-700">
                                                    {err.error_message}
                                                </p>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        {/* ══════════════════════════════════════════════════════
                            SECTION 6 — Stats base de données
                        ══════════════════════════════════════════════════════ */}
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Database className="h-4 w-4 text-primary" />
                                    Base de données
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                                    {data.db_stats.map((stat) => (
                                        <div
                                            key={stat.label}
                                            className="rounded-lg border bg-muted/30 px-3 py-2.5"
                                        >
                                            <p className="mb-0.5 text-[10px] tracking-wide text-muted-foreground uppercase">
                                                {stat.label}
                                            </p>
                                            <p className="text-lg font-bold tabular-nums">
                                                {fmt(stat.count)}
                                            </p>
                                            <p className="font-mono text-[9px] text-muted-foreground">
                                                {stat.table}
                                            </p>
                                        </div>
                                    ))}
                                </div>
                            </CardContent>
                        </Card>

                        {/* ══════════════════════════════════════════════════════
                            SECTION 7 — Couverture des données
                        ══════════════════════════════════════════════════════ */}
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Layers className="h-4 w-4 text-primary" />
                                    Couverture des données
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-6">
                                {(
                                    [
                                        {
                                            key: 'module_reprise' as const,
                                            label: 'Module Reprise',
                                            subtitle:
                                                'entreprises (table companies)',
                                        },
                                        {
                                            key: 'module_cessions' as const,
                                            label: 'Module Cessions',
                                            subtitle:
                                                'SIRENs distincts (table bodacc_scan)',
                                        },
                                        {
                                            key: 'module_vendeur' as const,
                                            label: 'Module Vendeur',
                                            subtitle:
                                                'scores probabilité de cession calculés',
                                        },
                                    ] as const
                                ).map(({ key, label, subtitle }) => {
                                    const group = data.coverage[key];
                                    if (!group || group.items.length === 0)
                                        return null;
                                    const barColor: Record<
                                        CoverageItem['color'],
                                        string
                                    > = {
                                        blue: 'bg-blue-400',
                                        cyan: 'bg-cyan-400',
                                        indigo: 'bg-indigo-500',
                                        green: 'bg-green-500',
                                        emerald: 'bg-emerald-500',
                                        purple: 'bg-purple-500',
                                    };
                                    return (
                                        <div key={key}>
                                            <div className="mb-3 flex items-baseline gap-2">
                                                <h3 className="text-sm font-semibold">
                                                    {label}
                                                </h3>
                                                <span className="text-xs text-muted-foreground">
                                                    {fmt(group.total)}{' '}
                                                    {subtitle}
                                                </span>
                                            </div>
                                            <div className="space-y-2.5">
                                                {group.items.map((item) => {
                                                    const p =
                                                        item.total > 0
                                                            ? Math.max(
                                                                  0,
                                                                  Math.round(
                                                                      (item.value /
                                                                          item.total) *
                                                                          100,
                                                                  ),
                                                              )
                                                            : 0;
                                                    return (
                                                        <div
                                                            key={item.label}
                                                            className="flex items-center gap-3"
                                                        >
                                                            <span className="w-48 shrink-0 text-right text-sm text-muted-foreground">
                                                                {item.label}
                                                            </span>
                                                            <div className="h-5 flex-1 overflow-hidden rounded bg-muted">
                                                                <div
                                                                    className={`h-full rounded transition-all ${barColor[item.color]}`}
                                                                    style={{
                                                                        width: `${p}%`,
                                                                    }}
                                                                />
                                                            </div>
                                                            <span className="w-44 shrink-0 text-sm tabular-nums">
                                                                <span className="font-semibold">
                                                                    {fmt(
                                                                        item.value,
                                                                    )}
                                                                </span>
                                                                <span className="text-muted-foreground">
                                                                    {' '}
                                                                    /{' '}
                                                                    {fmt(
                                                                        item.total,
                                                                    )}
                                                                </span>
                                                                <span className="ml-2 text-xs text-muted-foreground">
                                                                    ({p}%)
                                                                </span>
                                                            </span>
                                                        </div>
                                                    );
                                                })}
                                            </div>
                                        </div>
                                    );
                                })}
                                <p className="text-[11px] text-muted-foreground">
                                    Les valeurs sont calculées en temps réel
                                    depuis la base de données.
                                </p>
                            </CardContent>
                        </Card>

                        {/* ══════════════════════════════════════════════════════
                            SECTION 8 — Crons configurés
                        ══════════════════════════════════════════════════════ */}
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Terminal className="h-4 w-4 text-primary" />
                                    Tâches planifiées (Crons)
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="space-y-2">
                                    {data.crons.map((cron) => (
                                        <div
                                            key={cron.command}
                                            className="flex items-start gap-3 rounded-lg border px-4 py-3"
                                        >
                                            <Clock className="mt-0.5 h-4 w-4 shrink-0 text-muted-foreground" />
                                            <div className="min-w-0 flex-1">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="text-sm font-medium">
                                                        {cron.name}
                                                    </span>
                                                    <span className="rounded-full bg-blue-100 px-2 py-0.5 text-[10px] font-semibold text-blue-700">
                                                        {cron.schedule}
                                                    </span>
                                                </div>
                                                <p className="mt-0.5 text-xs text-muted-foreground">
                                                    {cron.description}
                                                </p>
                                            </div>
                                            <code className="shrink-0 rounded bg-muted px-2 py-1 font-mono text-[10px] text-muted-foreground">
                                                {cron.command}
                                            </code>
                                        </div>
                                    ))}
                                </div>
                            </CardContent>
                        </Card>
                    </>
                )}
            </div>
        </AppSidebarLayout>
    );
}
