import { StatsCard } from '@/components/common/StatsCard';
import { AlertTriangle, Building2, Target, TrendingDown } from 'lucide-react';
import React from 'react';
import type { Stats } from '@/types';

interface StatsCardsGridProps {
    stats: Stats;
}

export function StatsCardsGrid({ stats }: StatsCardsGridProps) {
    return (
        <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
            <StatsCard
                title="Total Entreprises"
                value={stats.total}
                icon={Building2}
                variant="default"
            />
            <StatsCard
                title="Liquidations"
                value={stats.by_status.liquidation}
                icon={TrendingDown}
                variant="destructive"
            />
            <StatsCard
                title="Redressements"
                value={stats.by_status.judicial_recovery}
                icon={AlertTriangle}
                variant="warning"
            />
            <StatsCard
                title="Cibles Identifiées"
                value={stats.targets}
                icon={Target}
                variant="info"
            />
        </div>
    );
}
