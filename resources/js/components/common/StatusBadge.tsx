import {
    AlertTriangle,
    HelpCircle,
    Shield,
    TrendingDown,
} from 'lucide-react';
import React from 'react';
import type { HealthStatus } from '@/types';

interface StatusBadgeProps {
    healthStatus: HealthStatus;
    isTarget?: boolean;
}

interface StatusConfig {
    label: string;
    className: string;
    icon: React.ComponentType<{ className?: string }>;
}

const statusConfigs: Record<HealthStatus, StatusConfig> = {
    liquidation: {
        label: 'Liquidation',
        className: 'bg-destructive/10 text-destructive border-destructive/20',
        icon: TrendingDown,
    },
    judicial_recovery: {
        label: 'Redressement',
        className: 'bg-orange-500/10 text-orange-500 border-orange-500/20',
        icon: AlertTriangle,
    },
    collective_procedure: {
        label: 'Procédure collective',
        className: 'bg-yellow-500/10 text-yellow-500 border-yellow-500/20',
        icon: AlertTriangle,
    },
    in_difficulty: {
        label: 'En difficulté',
        className: 'bg-yellow-500/10 text-yellow-500 border-yellow-500/20',
        icon: AlertTriangle,
    },
    healthy: {
        label: 'Saine',
        className: 'bg-green-500/10 text-green-500 border-green-500/20',
        icon: Shield,
    },
    unknown: {
        label: 'Inconnu',
        className: 'bg-gray-500/10 text-gray-500 border-gray-500/20',
        icon: HelpCircle,
    },
};

export function StatusBadge({ healthStatus, isTarget }: StatusBadgeProps) {
    const config = statusConfigs[healthStatus] || statusConfigs.unknown;
    const Icon = config.icon;

    return (
        <span
            className={`inline-flex items-center gap-1 rounded-md border px-2 py-1 text-xs font-medium ${config.className}`}
        >
            <Icon className="h-3 w-3" />
            {config.label}
        </span>
    );
}
