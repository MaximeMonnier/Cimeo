import { cn, getLevelLabel } from '@/lib/utils';
import type { OpportunityStats } from '@/types';
import {
    BarChart3,
    Clock,
    Database,
    Euro,
    Star,
    TrendingUp,
} from 'lucide-react';

interface Props {
    stats: OpportunityStats;
}

// Libellés depuis `LEVEL_LABELS` (source unique) — cette tuile en portait un 3ᵉ jeu, en anglais.
const LEVEL_CONFIG = {
    excellent: {
        color: 'text-green-600',
        bg: 'bg-green-50',
        border: 'border-green-200',
        bar: 'bg-green-500',
    },
    good: {
        color: 'text-blue-600',
        bg: 'bg-blue-50',
        border: 'border-blue-200',
        bar: 'bg-blue-500',
    },
    medium: {
        color: 'text-yellow-600',
        bg: 'bg-yellow-50',
        border: 'border-yellow-200',
        bar: 'bg-yellow-500',
    },
    low: {
        color: 'text-red-600',
        bg: 'bg-red-50',
        border: 'border-red-200',
        bar: 'bg-red-500',
    },
} as const;

export function OpportunitiesStatsBar({ stats }: Props) {
    const total = stats.total || 1; // évite division par zéro

    return (
        <div className="space-y-3">
            {/* Ligne 1 : KPIs globaux */}
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                <div className="flex items-center gap-3 rounded-lg border bg-card p-3">
                    <div className="flex h-9 w-9 flex-shrink-0 items-center justify-center rounded-full bg-primary/10">
                        <TrendingUp className="h-4 w-4 text-primary" />
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">
                            Total scorées
                        </p>
                        <p className="text-xl font-bold">
                            {stats.total.toLocaleString('fr-FR')}
                        </p>
                    </div>
                </div>

                <div className="flex items-center gap-3 rounded-lg border bg-card p-3">
                    <div className="flex h-9 w-9 flex-shrink-0 items-center justify-center rounded-full bg-green-50">
                        <BarChart3 className="h-4 w-4 text-green-600" />
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">
                            Score moyen
                        </p>
                        <p className="text-xl font-bold">
                            {stats.avg_score}
                            <span className="text-sm font-normal text-muted-foreground">
                                /100
                            </span>
                        </p>
                    </div>
                </div>

                <div className="flex items-center gap-3 rounded-lg border bg-card p-3">
                    <div className="flex h-9 w-9 flex-shrink-0 items-center justify-center rounded-full bg-blue-50">
                        <Database className="h-4 w-4 text-blue-600" />
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">
                            Données financières
                        </p>
                        <p className="text-xl font-bold">
                            {stats.with_financial_data.toLocaleString('fr-FR')}
                        </p>
                        <p className="text-[10px] text-muted-foreground">
                            {Math.round(
                                (stats.with_financial_data / total) * 100,
                            )}
                            % du total
                        </p>
                    </div>
                </div>

                <div className="flex items-center gap-3 rounded-lg border bg-card p-3">
                    <div className="flex h-9 w-9 flex-shrink-0 items-center justify-center rounded-full bg-orange-50">
                        <Clock className="h-4 w-4 text-orange-600" />
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">
                            Récentes (3 mois)
                        </p>
                        <p className="text-xl font-bold">
                            {stats.recent_3months.toLocaleString('fr-FR')}
                        </p>
                    </div>
                </div>

                <div className="flex items-center gap-3 rounded-lg border bg-card p-3">
                    <div className="flex h-9 w-9 flex-shrink-0 items-center justify-center rounded-full bg-purple-50">
                        <Euro className="h-4 w-4 text-purple-600" />
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">
                            Valorisées
                        </p>
                        <p className="text-xl font-bold">
                            {stats.with_valuation.toLocaleString('fr-FR')}
                        </p>
                        <p className="text-[10px] text-muted-foreground">
                            {Math.round((stats.with_valuation / total) * 100)}%
                            du total
                        </p>
                    </div>
                </div>
            </div>

            {/* Ligne 2 : répartition par niveau */}
            <div className="rounded-lg border bg-card p-3">
                <div className="mb-2 flex items-center gap-2">
                    <Star className="h-3.5 w-3.5 text-muted-foreground" />
                    <span className="text-xs font-medium text-muted-foreground">
                        Répartition par niveau
                    </span>
                </div>
                <div className="grid grid-cols-4 gap-2">
                    {(
                        Object.keys(
                            LEVEL_CONFIG,
                        ) as (keyof typeof LEVEL_CONFIG)[]
                    ).map((lvl) => {
                        const cfg = LEVEL_CONFIG[lvl];
                        const count = stats.by_level[lvl];
                        const pct = Math.round((count / total) * 100);
                        return (
                            <div
                                key={lvl}
                                className={cn(
                                    'rounded-md border px-2 py-1.5 text-center',
                                    cfg.bg,
                                    cfg.border,
                                )}
                            >
                                <p
                                    className={cn(
                                        'text-lg font-bold',
                                        cfg.color,
                                    )}
                                >
                                    {count.toLocaleString('fr-FR')}
                                </p>
                                <p
                                    className={cn(
                                        'text-xs font-medium',
                                        cfg.color,
                                    )}
                                >
                                    {getLevelLabel(lvl)}
                                </p>
                                <p className="text-[10px] text-muted-foreground">
                                    {pct}%
                                </p>
                            </div>
                        );
                    })}
                </div>

                {/* Barre de progression */}
                <div className="mt-2 flex h-2 w-full overflow-hidden rounded-full bg-muted">
                    {(
                        Object.keys(
                            LEVEL_CONFIG,
                        ) as (keyof typeof LEVEL_CONFIG)[]
                    ).map((lvl) => {
                        const pct = (stats.by_level[lvl] / total) * 100;
                        if (pct === 0) return null;
                        return (
                            <div
                                key={lvl}
                                className={cn(
                                    'h-full transition-all',
                                    LEVEL_CONFIG[lvl].bar,
                                )}
                                style={{ width: `${pct}%` }}
                                title={`${getLevelLabel(lvl)}: ${stats.by_level[lvl]}`}
                            />
                        );
                    })}
                </div>
            </div>
        </div>
    );
}
