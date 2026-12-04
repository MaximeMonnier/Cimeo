import type { Company, HealthStatus } from '@/types';
import {
    AlertTriangle,
    Calendar,
    Clock,
    FileText,
    HelpCircle,
    Shield,
    Target,
    TrendingDown,
} from 'lucide-react';
import React from 'react';

interface HealthStatusCardProps {
    company: Company;
}

interface StatusConfig {
    label: string;
    className: string;
    icon: React.ComponentType<{ className?: string }>;
    cardClass: string;
}

const statusConfigs: Record<HealthStatus, StatusConfig> = {
    liquidation: {
        label: 'Liquidation Judiciaire',
        className: 'bg-destructive/10 text-destructive border-destructive/20',
        icon: TrendingDown,
        cardClass: 'border-destructive/20 bg-destructive/5',
    },
    judicial_recovery: {
        label: 'Redressement Judiciaire',
        className: 'bg-orange-500/10 text-orange-500 border-orange-500/20',
        icon: AlertTriangle,
        cardClass: 'border-orange-500/20 bg-orange-500/5',
    },
    collective_procedure: {
        label: 'Procédure Collective',
        className: 'bg-yellow-500/10 text-yellow-500 border-yellow-500/20',
        icon: AlertTriangle,
        cardClass: 'border-yellow-500/20 bg-yellow-500/5',
    },
    in_difficulty: {
        label: 'En Difficulté',
        className: 'bg-yellow-500/10 text-yellow-500 border-yellow-500/20',
        icon: AlertTriangle,
        cardClass: 'border-yellow-500/20 bg-yellow-500/5',
    },
    healthy: {
        label: 'Situation Saine',
        className: 'bg-green-500/10 text-green-500 border-green-500/20',
        icon: Shield,
        cardClass: 'border-green-500/20 bg-green-500/5',
    },
    unknown: {
        label: 'Statut Inconnu',
        className: 'bg-gray-500/10 text-gray-500 border-gray-500/20',
        icon: HelpCircle,
        cardClass: 'border-gray-500/20 bg-gray-500/5',
    },
};

export function HealthStatusCard({ company }: HealthStatusCardProps) {
    const formatDate = (dateString: string | null): string => {
        if (!dateString) return '-';
        return new Date(dateString).toLocaleDateString('fr-FR', {
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        });
    };

    const statusConfig =
        statusConfigs[company.health_status] || statusConfigs.unknown;
    const StatusIcon = statusConfig.icon;

    return (
        <div
            className={`rounded-lg border p-6 shadow-sm ${statusConfig.cardClass}`}
        >
            <div className="flex items-start justify-between gap-4">
                <div className="flex items-center gap-3">
                    <div
                        className={`rounded-full p-3 ${statusConfig.className.replace('/10', '/20')}`}
                    >
                        <StatusIcon className="h-6 w-6" />
                    </div>
                    <div>
                        <p className="text-sm font-medium text-muted-foreground">
                            Statut de santé
                        </p>
                        <p className="text-2xl font-bold">
                            {statusConfig.label}
                        </p>
                    </div>
                </div>
                {company.is_target && (
                    <span className="inline-flex items-center gap-1 rounded-full border border-primary/20 bg-primary/10 px-3 py-1 text-sm font-medium text-primary">
                        <Target className="h-4 w-4" />
                        Cible identifiée
                    </span>
                )}
            </div>
            {(company.procedure_date ||
                company.procedure_type ||
                company.last_synced_at) && (
                <div className="mt-4 flex flex-wrap gap-4 border-t pt-4">
                    {company.procedure_date && (
                        <div className="flex items-center gap-2">
                            <Calendar className="h-4 w-4 text-muted-foreground" />
                            <div>
                                <p className="text-xs text-muted-foreground">
                                    Date de la procédure
                                </p>
                                <p className="font-medium">
                                    {formatDate(company.procedure_date)}
                                </p>
                            </div>
                        </div>
                    )}
                    {company.procedure_type && (
                        <div className="flex items-center gap-2">
                            <FileText className="h-4 w-4 text-muted-foreground" />
                            <div>
                                <p className="text-xs text-muted-foreground">
                                    Type de procédure
                                </p>
                                <p className="font-medium">
                                    {company.procedure_type}
                                </p>
                            </div>
                        </div>
                    )}
                    {company.last_synced_at && (
                        <div className="flex items-center gap-2">
                            <Clock className="h-4 w-4 text-muted-foreground" />
                            <div>
                                <p className="text-xs text-muted-foreground">
                                    Dernière synchronisation
                                </p>
                                <p className="font-medium">
                                    {formatDate(company.last_synced_at)}
                                </p>
                            </div>
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}
