import { router } from '@inertiajs/react';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import TimelineChart from '@/components/analytics/TimelineChart';
import SectorChart from '@/components/analytics/SectorChart';
import {
    BarChart, Bar, XAxis, YAxis, CartesianGrid, Tooltip,
    ResponsiveContainer, Cell,
} from 'recharts';
import { BarChart2, Users, Zap, TrendingUp, MapPin, User } from 'lucide-react';
import { route } from 'ziggy-js';
import type { TimelineDataPoint } from '@/types';

// ─── Types ────────────────────────────────────────────────────────────────────

interface DistributionItem {
    level: string;
    label: string;
    count: number;
    pct: number;
}

interface ScoreFamilleItem {
    famille: string;
    avg_score: number;
    count: number;
}

interface AgeDirigeantItem {
    tranche: number;
    label: string;
    count: number;
}

interface DepartementItem {
    dept: string;
    count: number;
}

interface ConfidenceData {
    high: number;
    medium: number;
    low: number;
}

interface PageProps {
    distribution: DistributionItem[];
    score_by_famille: ScoreFamilleItem[];
    age_dirigeant: AgeDirigeantItem[];
    top_departements: DepartementItem[];
    signaux_mensuel: TimelineDataPoint[];
    total_scores: number;
    avg_score: number;
    confidence: ConfidenceData;
    months: number;
}

// ─── Constantes ───────────────────────────────────────────────────────────────

const LEVEL_COLORS: Record<string, string> = {
    tres_probable: '#16a34a',
    probable:      '#2563eb',
    possible:      '#ca8a04',
    faible:        '#6b7280',
};

const AGE_COLOR = '#8b5cf6';
const DEPT_COLOR = '#10b981';

// ─── Page ─────────────────────────────────────────────────────────────────────

export default function Analyse({
    distribution,
    score_by_famille,
    age_dirigeant,
    top_departements,
    signaux_mensuel,
    total_scores,
    avg_score,
    confidence,
    months,
}: PageProps) {

    function handleMonthsChange(m: number) {
        router.visit(route('module-vendeur.analyse'), {
            data: { months: m },
            only: ['signaux_mensuel', 'months'],
            preserveState: true,
            preserveScroll: true,
        });
    }

    // Adapter score_by_famille au format attendu par SectorChart
    const secteurData = score_by_famille.reduce<Record<string, { count: number; avg_score: number; label?: string }>>(
        (acc, item) => ({ ...acc, [item.famille]: { count: item.count, avg_score: item.avg_score, label: item.famille } }),
        {}
    );

    const confTotal = confidence.high + confidence.medium + confidence.low;

    return (
        <AppSidebarLayout>
            <div className="space-y-6">

                {/* ── En-tête ── */}
                <div>
                    <h1 className="text-3xl font-bold mb-1">Analyse — Module Vendeur</h1>
                    <p className="text-muted-foreground">
                        Distribution des probabilités de cession et signaux pré-cession
                    </p>
                </div>

                {/* ── KPIs ── */}
                <div className="grid gap-4 sm:grid-cols-3">
                    <div className="rounded-lg border bg-card p-5 shadow-sm">
                        <div className="flex items-center gap-3 mb-3">
                            <div className="rounded-full bg-blue-500/10 p-2.5">
                                <BarChart2 className="h-5 w-5 text-blue-500" />
                            </div>
                            <p className="text-sm font-medium text-muted-foreground">Vendeurs scorés</p>
                        </div>
                        <p className="text-3xl font-bold text-blue-600 tabular-nums">
                            {total_scores.toLocaleString('fr-FR')}
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">scores de probabilité calculés</p>
                    </div>

                    <div className="rounded-lg border bg-card p-5 shadow-sm">
                        <div className="flex items-center gap-3 mb-3">
                            <div className="rounded-full bg-emerald-500/10 p-2.5">
                                <Zap className="h-5 w-5 text-emerald-500" />
                            </div>
                            <p className="text-sm font-medium text-muted-foreground">Très probables</p>
                        </div>
                        <p className="text-3xl font-bold text-emerald-600 tabular-nums">
                            {(distribution.find(d => d.level === 'tres_probable')?.count ?? 0).toLocaleString('fr-FR')}
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            {distribution.find(d => d.level === 'tres_probable')?.pct ?? 0}% des scorés
                        </p>
                    </div>

                    <div className="rounded-lg border bg-card p-5 shadow-sm">
                        <div className="flex items-center gap-3 mb-3">
                            <div className="rounded-full bg-orange-500/10 p-2.5">
                                <TrendingUp className="h-5 w-5 text-orange-500" />
                            </div>
                            <p className="text-sm font-medium text-muted-foreground">Score moyen</p>
                        </div>
                        <p className="text-3xl font-bold text-orange-600 tabular-nums">{avg_score}/100</p>
                        <p className="mt-1 text-xs text-muted-foreground">probabilité de cession</p>
                    </div>
                </div>

                {/* ── Distribution + Confiance ── */}
                <div className="grid grid-cols-1 md:grid-cols-2 gap-6">

                    {/* Distribution niveaux */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Users className="h-4 w-4 text-primary" />
                                Distribution des niveaux
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {distribution.map(item => (
                                <div key={item.level}>
                                    <div className="flex items-center justify-between mb-1 text-sm">
                                        <span className="font-medium">{item.label}</span>
                                        <span className="tabular-nums text-muted-foreground">
                                            {item.count.toLocaleString('fr-FR')} · {item.pct}%
                                        </span>
                                    </div>
                                    <div className="h-2.5 w-full rounded-full bg-muted overflow-hidden">
                                        <div
                                            className="h-full rounded-full transition-all"
                                            style={{ width: `${item.pct}%`, backgroundColor: LEVEL_COLORS[item.level] }}
                                        />
                                    </div>
                                </div>
                            ))}
                        </CardContent>
                    </Card>

                    {/* Niveau de confiance */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <BarChart2 className="h-4 w-4 text-primary" />
                                Niveau de confiance des scores
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {([
                                { key: 'high',   label: 'Élevé',  color: '#16a34a' },
                                { key: 'medium', label: 'Moyen',  color: '#ca8a04' },
                                { key: 'low',    label: 'Faible', color: '#6b7280' },
                            ] as const).map(({ key, label, color }) => {
                                const count = confidence[key];
                                const pct = confTotal > 0 ? Math.round((count / confTotal) * 100) : 0;
                                return (
                                    <div key={key}>
                                        <div className="flex items-center justify-between mb-1 text-sm">
                                            <span className="font-medium">{label}</span>
                                            <span className="tabular-nums text-muted-foreground">
                                                {count.toLocaleString('fr-FR')} · {pct}%
                                            </span>
                                        </div>
                                        <div className="h-2.5 w-full rounded-full bg-muted overflow-hidden">
                                            <div
                                                className="h-full rounded-full transition-all"
                                                style={{ width: `${pct}%`, backgroundColor: color }}
                                            />
                                        </div>
                                    </div>
                                );
                            })}
                            <p className="text-xs text-muted-foreground pt-1">
                                La confiance est haute quand ≥ 4 critères sont renseignés (âge dirigeant, date création, code NAF, signaux).
                            </p>
                        </CardContent>
                    </Card>
                </div>

                {/* ── Évolution signaux (TimelineChart réutilisé) ── */}
                <TimelineChart
                    data={signaux_mensuel}
                    months={months}
                    onMonthsChange={handleMonthsChange}
                />

                {/* ── Score moyen par secteur (SectorChart réutilisé) ── */}
                {Object.keys(secteurData).length > 0 && (
                    <SectorChart data={secteurData} />
                )}

                {/* ── Âge dirigeants + Top départements ── */}
                <div className="grid grid-cols-1 md:grid-cols-2 gap-6">

                    {/* Âge des dirigeants */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <User className="h-4 w-4 text-primary" />
                                Âge des dirigeants (vendeurs scorés)
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {age_dirigeant.length === 0 ? (
                                <p className="text-sm text-muted-foreground">Données insuffisantes.</p>
                            ) : (
                                <ResponsiveContainer width="100%" height={240}>
                                    <BarChart data={age_dirigeant} margin={{ top: 4, right: 8, left: -20, bottom: 0 }}>
                                        <CartesianGrid strokeDasharray="3 3" vertical={false} />
                                        <XAxis dataKey="label" tick={{ fontSize: 11 }} />
                                        <YAxis tick={{ fontSize: 11 }} />
                                        <Tooltip
                                            formatter={(v: number) => [v.toLocaleString('fr-FR'), 'Dirigeants']}
                                            labelFormatter={(l) => `Tranche : ${l}`}
                                        />
                                        <Bar dataKey="count" fill={AGE_COLOR} radius={[4, 4, 0, 0]} maxBarSize={48}>
                                            {age_dirigeant.map((entry) => (
                                                <Cell
                                                    key={entry.tranche}
                                                    fill={entry.tranche >= 60 ? '#d97706' : AGE_COLOR}
                                                />
                                            ))}
                                        </Bar>
                                    </BarChart>
                                </ResponsiveContainer>
                            )}
                        </CardContent>
                    </Card>

                    {/* Top départements très probables */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <MapPin className="h-4 w-4 text-primary" />
                                Top 10 départements — Très probables
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {top_departements.length === 0 ? (
                                <p className="text-sm text-muted-foreground">Données insuffisantes.</p>
                            ) : (
                                <ResponsiveContainer width="100%" height={240}>
                                    <BarChart
                                        data={top_departements}
                                        layout="vertical"
                                        margin={{ top: 4, right: 24, left: 8, bottom: 0 }}
                                    >
                                        <CartesianGrid strokeDasharray="3 3" horizontal={false} />
                                        <XAxis type="number" tick={{ fontSize: 11 }} />
                                        <YAxis dataKey="dept" type="category" tick={{ fontSize: 11 }} width={30} />
                                        <Tooltip
                                            formatter={(v: number) => [v.toLocaleString('fr-FR'), 'Très probables']}
                                            labelFormatter={(l) => `Dép. ${l}`}
                                        />
                                        <Bar dataKey="count" fill={DEPT_COLOR} radius={[0, 4, 4, 0]} maxBarSize={20} />
                                    </BarChart>
                                </ResponsiveContainer>
                            )}
                        </CardContent>
                    </Card>
                </div>

            </div>
        </AppSidebarLayout>
    );
}
