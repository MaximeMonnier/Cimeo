import { router } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { StatsCard } from '@/components/common/StatsCard';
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
    top_vendeurs: VendeurRow[];
    year: number;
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

// ─── Page ─────────────────────────────────────────────────────────────────────

export default function Dashboard({ stats, top_vendeurs }: PageProps) {
    return (
        <AppSidebarLayout>
            <div className="flex flex-col gap-6 p-6 max-w-6xl mx-auto">
                {/* Header */}
                <div>
                    <p className="text-xs text-muted-foreground mb-1">
                        Module Vendeur &rsaquo; Vue d'ensemble
                    </p>
                    <h1 className="text-2xl font-bold">Module Vendeur — Identification proactive</h1>
                    <p className="text-sm text-muted-foreground mt-0.5">
                        Entreprises présentant des signaux de cession imminente dans les 24 derniers mois
                    </p>
                </div>

                {/* KPI Cards */}
                <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
                    <StatsCard
                        icon={Users}
                        title="Vendeurs potentiels"
                        value={stats.total_vendeurs.toLocaleString('fr-FR')}
                    />
                    <StatsCard
                        icon={Activity}
                        title="Changement direction"
                        value={`${stats.pct_direction}%`}
                    />
                    <StatsCard
                        icon={TrendingUp}
                        title="Modification capital"
                        value={`${stats.pct_capital}%`}
                    />
                    <StatsCard
                        icon={Briefcase}
                        title="Acheteurs identifiés"
                        value={stats.nb_acquereurs.toLocaleString('fr-FR')}
                    />
                </div>

                {/* Signaux détaillés */}
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    {[
                        { label: 'Changement direction', pct: stats.pct_direction, count: stats.avec_changement_direction, color: '#3b82f6' },
                        { label: 'Modification capital',  pct: stats.pct_capital,   count: stats.avec_modification_capital, color: '#eab308' },
                        { label: 'Changement de siège',   pct: stats.pct_siege,     count: stats.avec_changement_siege,     color: '#f97316' },
                    ].map(s => (
                        <Card key={s.label}>
                            <CardContent className="pt-4 pb-4">
                                <div className="flex items-end justify-between mb-2">
                                    <span className="text-sm text-muted-foreground">{s.label}</span>
                                    <span className="text-2xl font-bold tabular-nums" style={{ color: s.color }}>
                                        {s.pct}%
                                    </span>
                                </div>
                                <div className="w-full h-1.5 rounded-full bg-muted overflow-hidden">
                                    <div className="h-full rounded-full" style={{ width: `${s.pct}%`, background: s.color }} />
                                </div>
                                <p className="text-xs text-muted-foreground mt-1 tabular-nums">
                                    {s.count.toLocaleString('fr-FR')} / {stats.total_vendeurs.toLocaleString('fr-FR')} entreprises
                                </p>
                            </CardContent>
                        </Card>
                    ))}
                </div>

                {/* Top 10 vendeurs potentiels */}
                <Card>
                    <CardHeader className="pb-2">
                        <div className="flex items-center justify-between flex-wrap gap-2">
                            <CardTitle className="text-sm font-medium">
                                Top 10 vendeurs potentiels — par nombre de signaux
                            </CardTitle>
                            <button
                                onClick={() => router.visit(route('module-vendeur.vendeurs'))}
                                className="text-xs text-primary hover:underline"
                            >
                                Voir tous →
                            </button>
                        </div>
                        <p className="text-xs text-muted-foreground">
                            Entreprises avec le plus de modifications BODACC dans les 24 derniers mois, sans cession enregistrée
                        </p>
                    </CardHeader>
                    <CardContent className="pt-0">
                        {top_vendeurs.length === 0 ? (
                            <div className="py-8 text-center text-sm text-muted-foreground">Aucune donnée</div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b text-left">
                                            <th className="pb-2 font-medium text-muted-foreground pr-4">Entreprise</th>
                                            <th className="pb-2 font-medium text-muted-foreground pr-4">Secteur</th>
                                            <th className="pb-2 font-medium text-muted-foreground text-right pr-4">Signaux</th>
                                            <th className="pb-2 font-medium text-muted-foreground text-right pr-4">Âge dir.</th>
                                            <th className="pb-2 font-medium text-muted-foreground text-right">Score M&A</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {top_vendeurs.map((row, idx) => {
                                            const age = calcAge(row.date_naissance_dirigeant);
                                            return (
                                                <tr
                                                    key={row.siren}
                                                    className="border-b last:border-0 hover:bg-muted/30 transition-colors cursor-pointer"
                                                    onClick={() => window.location.assign(`/module-cessions/cessions/${row.siren}`)}
                                                >
                                                    <td className="py-2.5 pr-4">
                                                        <div className="flex items-center gap-2">
                                                            <span className="text-xs text-muted-foreground w-5 text-right tabular-nums">{idx + 1}</span>
                                                            <div>
                                                                <div className="font-medium text-sm">{row.raison_sociale ?? row.siren}</div>
                                                                <div className="text-xs text-muted-foreground font-mono">{row.siren}</div>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td className="py-2.5 pr-4">
                                                        {row.code_naf ? (
                                                            <span className="text-xs">{nafLabel(row.code_naf)}</span>
                                                        ) : (
                                                            <span className="text-muted-foreground text-xs">—</span>
                                                        )}
                                                    </td>
                                                    <td className="py-2.5 text-right pr-4">
                                                        <span className={`text-sm font-semibold tabular-nums ${row.nb_signaux >= 3 ? 'text-orange-600' : 'text-foreground'}`}>
                                                            {row.nb_signaux}
                                                        </span>
                                                    </td>
                                                    <td className="py-2.5 text-right pr-4">
                                                        {age !== null ? (
                                                            <span className={`text-xs tabular-nums px-1.5 py-0.5 rounded border ${age >= 55 ? 'text-orange-600 bg-orange-50 border-orange-200' : 'text-muted-foreground border-transparent'}`}>
                                                                {age} ans
                                                            </span>
                                                        ) : (
                                                            <span className="text-muted-foreground text-xs">—</span>
                                                        )}
                                                    </td>
                                                    <td className="py-2.5 text-right">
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
                    </CardContent>
                </Card>

                {/* Liens rapides */}
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <Card
                        className="cursor-pointer hover:bg-muted/30 transition-colors"
                        onClick={() => router.visit(route('module-vendeur.vendeurs'))}
                    >
                        <CardContent className="pt-4 pb-4 flex items-center gap-4">
                            <Users className="h-8 w-8 text-muted-foreground" />
                            <div>
                                <div className="font-medium text-sm">Vendeurs potentiels</div>
                                <div className="text-xs text-muted-foreground">
                                    Filtrez par secteur, département, âge du dirigeant
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                    <Card
                        className="cursor-pointer hover:bg-muted/30 transition-colors"
                        onClick={() => router.visit(route('module-vendeur.acquereurs'))}
                    >
                        <CardContent className="pt-4 pb-4 flex items-center gap-4">
                            <Briefcase className="h-8 w-8 text-muted-foreground" />
                            <div>
                                <div className="font-medium text-sm">Acheteurs actifs</div>
                                <div className="text-xs text-muted-foreground">
                                    Entreprises et personnes ayant acquis plusieurs fonds
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppSidebarLayout>
    );
}
