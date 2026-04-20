import { router } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Skeleton } from '@/components/ui/skeleton';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { getLevelBadgeClass } from '@/lib/utils';
import { nafLabel } from '@/utils/nafUtils';
import { Users, TrendingUp, Briefcase, Activity } from 'lucide-react';
import { route } from 'ziggy-js';

// ─── Types ────────────────────────────────────────────────────────────────────

interface VendeurStats {
    total_vendeurs: number;
    avec_changement_direction: number;
    avec_modification_capital: number;
    avec_changement_siege: number;
    nb_acquereurs: number;
    pct_direction: number;
    pct_capital: number;
    pct_siege: number;
}

interface VendeurRow {
    siren: string;
    raison_sociale: string | null;
    code_naf: string | null;
    date_naissance_dirigeant: string | null;
    nom_dirigeant: string | null;
    code_postal: string | null;
    nb_signaux: number;
    dernier_signal: string | null;
    opportunity_score: number | null;
    opportunity_level: string | null;
    company_id: number | null;
}

interface PageProps {
    stats: VendeurStats;
    top_vendeurs: VendeurRow[] | null | undefined;
}

// ─── Helpers ──────────────────────────────────────────────────────────────────

function calcAge(dateStr: string | null): number | null {
    if (!dateStr) return null;
    try {
        const parts = dateStr.substring(0, 7).split('-');
        if (parts.length < 2) return null;
        const birth = new Date(parseInt(parts[0]), parseInt(parts[1]) - 1, 1);
        const now   = new Date();
        const age   = now.getFullYear() - birth.getFullYear()
                    - (now < new Date(now.getFullYear(), birth.getMonth(), birth.getDate()) ? 1 : 0);
        return age < 18 || age > 110 ? null : age;
    } catch {
        return null;
    }
}

function fmt(n: number): string {
    return n.toLocaleString('fr-FR');
}

// ─── Page ─────────────────────────────────────────────────────────────────────

export default function Dashboard({ stats, top_vendeurs }: PageProps) {
    return (
        <AppSidebarLayout>
            <div className="space-y-6">

                {/* ── En-tête ── */}
                <div className="flex items-start justify-between flex-wrap gap-4">
                    <div>
                        <h1 className="text-3xl font-bold mb-1">Module Vendeur</h1>
                        <p className="text-muted-foreground">
                            Identification proactive de vendeurs potentiels — signaux pré-cession sur 24 mois
                        </p>
                    </div>
                </div>

                {/* ── KPIs ── */}
                <div>
                    <h2 className="text-xs font-semibold uppercase tracking-wider text-muted-foreground mb-3">
                        Vue d'ensemble
                    </h2>
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">

                        <div className="rounded-lg border bg-card p-5 shadow-sm">
                            <div className="flex items-center gap-3 mb-3">
                                <div className="rounded-full bg-blue-500/10 p-2.5">
                                    <Users className="h-5 w-5 text-blue-500" />
                                </div>
                                <p className="text-sm font-medium text-muted-foreground">Vendeurs potentiels</p>
                            </div>
                            <p className="text-3xl font-bold text-blue-600 tabular-nums">{fmt(stats.total_vendeurs)}</p>
                            <p className="mt-1 text-xs text-muted-foreground">modifications sans cession (24 mois)</p>
                        </div>

                        <div className="rounded-lg border bg-card p-5 shadow-sm">
                            <div className="flex items-center gap-3 mb-3">
                                <div className="rounded-full bg-orange-500/10 p-2.5">
                                    <Activity className="h-5 w-5 text-orange-500" />
                                </div>
                                <p className="text-sm font-medium text-muted-foreground">Chgt. direction</p>
                            </div>
                            <p className="text-3xl font-bold text-orange-600 tabular-nums">{stats.pct_direction}%</p>
                            <p className="mt-1 text-xs text-muted-foreground">{fmt(stats.avec_changement_direction)} entreprises</p>
                        </div>

                        <div className="rounded-lg border bg-card p-5 shadow-sm">
                            <div className="flex items-center gap-3 mb-3">
                                <div className="rounded-full bg-yellow-500/10 p-2.5">
                                    <TrendingUp className="h-5 w-5 text-yellow-500" />
                                </div>
                                <p className="text-sm font-medium text-muted-foreground">Modif. capital</p>
                            </div>
                            <p className="text-3xl font-bold text-yellow-600 tabular-nums">{stats.pct_capital}%</p>
                            <p className="mt-1 text-xs text-muted-foreground">{fmt(stats.avec_modification_capital)} entreprises</p>
                        </div>

                        <div className="rounded-lg border bg-card p-5 shadow-sm">
                            <div className="flex items-center gap-3 mb-3">
                                <div className="rounded-full bg-green-500/10 p-2.5">
                                    <Briefcase className="h-5 w-5 text-green-500" />
                                </div>
                                <p className="text-sm font-medium text-muted-foreground">Acheteurs identifiés</p>
                            </div>
                            <p className="text-3xl font-bold text-green-600 tabular-nums">{fmt(stats.nb_acquereurs)}</p>
                            <p className="mt-1 text-xs text-muted-foreground">acquéreurs actifs (2024–2025)</p>
                        </div>
                    </div>
                </div>

                {/* ── Signaux détaillés ── */}
                <div>
                    <h2 className="text-xs font-semibold uppercase tracking-wider text-muted-foreground mb-3">
                        Répartition des signaux
                    </h2>
                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        {[
                            { label: 'Changement direction', pct: stats.pct_direction, count: stats.avec_changement_direction, color: '#3b82f6', bg: 'bg-blue-500' },
                            { label: 'Modification capital',  pct: stats.pct_capital,   count: stats.avec_modification_capital, color: '#eab308', bg: 'bg-yellow-500' },
                            { label: 'Changement de siège',   pct: stats.pct_siege,     count: stats.avec_changement_siege,     color: '#f97316', bg: 'bg-orange-500' },
                        ].map(s => (
                            <div key={s.label} className="rounded-lg border bg-card p-5 shadow-sm">
                                <div className="flex items-end justify-between mb-2">
                                    <span className="text-sm text-muted-foreground">{s.label}</span>
                                    <span className="text-2xl font-bold tabular-nums" style={{ color: s.color }}>{s.pct}%</span>
                                </div>
                                <div className="w-full h-1.5 rounded-full bg-muted overflow-hidden">
                                    <div className={`h-full rounded-full ${s.bg}`} style={{ width: `${s.pct}%` }} />
                                </div>
                                <p className="text-xs text-muted-foreground mt-2 tabular-nums">
                                    {fmt(s.count)} / {fmt(stats.total_vendeurs)} entreprises
                                </p>
                            </div>
                        ))}
                    </div>
                </div>

                {/* ── Top vendeurs ── */}
                <div>
                    <div className="flex items-center justify-between mb-3">
                        <h2 className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                            Top 10 vendeurs potentiels — par nombre de signaux
                        </h2>
                        <button
                            onClick={() => router.visit(route('module-vendeur.vendeurs'))}
                            className="text-xs text-primary hover:underline"
                        >
                            Voir tous →
                        </button>
                    </div>
                    <div className="rounded-lg border bg-card shadow-sm overflow-hidden">
                        {top_vendeurs == null ? (
                            <div className="p-4 space-y-3">
                                {Array.from({ length: 5 }).map((_, i) => (
                                    <div key={i} className="flex items-center gap-4">
                                        <Skeleton className="h-4 w-4 shrink-0" />
                                        <Skeleton className="h-4 flex-1" />
                                        <Skeleton className="h-4 w-24" />
                                        <Skeleton className="h-4 w-12" />
                                        <Skeleton className="h-4 w-16" />
                                    </div>
                                ))}
                            </div>
                        ) : top_vendeurs.length === 0 ? (
                            <div className="py-12 text-center text-sm text-muted-foreground">Aucune donnée</div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="border-b bg-muted/30">
                                        <tr>
                                            <th className="py-3 px-4 text-left font-medium text-muted-foreground">Entreprise</th>
                                            <th className="py-3 px-4 text-left font-medium text-muted-foreground">Secteur</th>
                                            <th className="py-3 px-4 text-right font-medium text-muted-foreground">Signaux</th>
                                            <th className="py-3 px-4 text-right font-medium text-muted-foreground">Âge dir.</th>
                                            <th className="py-3 px-4 text-right font-medium text-muted-foreground">Score M&A</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {top_vendeurs.map((row, idx) => {
                                            const age = calcAge(row.date_naissance_dirigeant);
                                            return (
                                                <tr
                                                    key={row.siren}
                                                    role="link"
                                                    tabIndex={0}
                                                    className="border-b last:border-0 hover:bg-muted/30 transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                                                    onClick={() => router.visit(route('module-vendeur.vendeur-detail', { siren: row.siren }))}
                                                    onKeyDown={(event) => {
                                                        if (event.key === 'Enter' || event.key === ' ') {
                                                            event.preventDefault();
                                                            router.visit(route('module-vendeur.vendeur-detail', { siren: row.siren }));
                                                        }
                                                    }}
                                                >
                                                    <td className="py-3 px-4">
                                                        <div className="flex items-center gap-2">
                                                            <span className="text-xs text-muted-foreground w-5 text-right tabular-nums shrink-0">{idx + 1}</span>
                                                            <div>
                                                                <div className="font-medium">{row.raison_sociale ?? row.siren}</div>
                                                                <div className="text-xs text-muted-foreground font-mono">{row.siren}</div>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td className="py-3 px-4">
                                                        {row.code_naf ? (
                                                            <span className="text-xs text-muted-foreground">{nafLabel(row.code_naf)}</span>
                                                        ) : (
                                                            <span className="text-muted-foreground text-xs">—</span>
                                                        )}
                                                    </td>
                                                    <td className="py-3 px-4 text-right">
                                                        <span className={`font-semibold tabular-nums ${row.nb_signaux >= 3 ? 'text-orange-600' : 'text-foreground'}`}>
                                                            {row.nb_signaux}
                                                        </span>
                                                    </td>
                                                    <td className="py-3 px-4 text-right">
                                                        {age !== null ? (
                                                            <span className={`text-xs tabular-nums px-1.5 py-0.5 rounded border ${age >= 55 ? 'text-orange-600 bg-orange-50 border-orange-200' : 'text-muted-foreground border-transparent'}`}>
                                                                {age} ans
                                                            </span>
                                                        ) : (
                                                            <span className="text-muted-foreground text-xs">—</span>
                                                        )}
                                                    </td>
                                                    <td className="py-3 px-4 text-right">
                                                        {row.opportunity_score !== null ? (
                                                            <Badge className={getLevelBadgeClass(row.opportunity_level ?? 'low')}>
                                                                {row.opportunity_score}/100
                                                            </Badge>
                                                        ) : (
                                                            <span className="text-muted-foreground text-xs">—</span>
                                                        )}
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>
                </div>

                {/* ── Liens rapides ── */}
                <div>
                    <h2 className="text-xs font-semibold uppercase tracking-wider text-muted-foreground mb-3">
                        Accès rapide
                    </h2>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <button
                            className="rounded-lg border bg-card p-5 shadow-sm text-left hover:bg-muted/30 transition-colors"
                            onClick={() => router.visit(route('module-vendeur.vendeurs'))}
                        >
                            <div className="flex items-center gap-3 mb-2">
                                <div className="rounded-full bg-blue-500/10 p-2">
                                    <Users className="h-4 w-4 text-blue-500" />
                                </div>
                                <span className="font-medium">Vendeurs potentiels</span>
                            </div>
                            <p className="text-xs text-muted-foreground">Filtrez par secteur, département, âge du dirigeant</p>
                        </button>
                        <button
                            className="rounded-lg border bg-card p-5 shadow-sm text-left hover:bg-muted/30 transition-colors"
                            onClick={() => router.visit(route('module-vendeur.acquereurs'))}
                        >
                            <div className="flex items-center gap-3 mb-2">
                                <div className="rounded-full bg-green-500/10 p-2">
                                    <Briefcase className="h-4 w-4 text-green-500" />
                                </div>
                                <span className="font-medium">Acheteurs actifs</span>
                            </div>
                            <p className="text-xs text-muted-foreground">Entreprises et personnes ayant acquis plusieurs fonds</p>
                        </button>
                    </div>
                </div>

            </div>
        </AppSidebarLayout>
    );
}
