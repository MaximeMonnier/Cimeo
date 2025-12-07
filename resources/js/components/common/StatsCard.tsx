import { LucideIcon } from 'lucide-react';
import React from 'react';

interface StatsCardProps {
    title: string;
    value: number | string;
    icon: LucideIcon;
    variant?: 'default' | 'destructive' | 'warning' | 'success' | 'info';
}

const variantClasses = {
    default: {
        card: 'rounded-lg border bg-card p-6 shadow-sm',
        iconBg: 'bg-primary/10',
        iconColor: 'text-primary',
        valueColor: 'text-foreground',
    },
    destructive: {
        card: 'rounded-lg border bg-destructive/10 p-6 shadow-sm',
        iconBg: 'bg-destructive/20',
        iconColor: 'text-destructive',
        valueColor: 'text-destructive',
    },
    warning: {
        card: 'rounded-lg border bg-orange-500/10 p-6 shadow-sm',
        iconBg: 'bg-orange-500/20',
        iconColor: 'text-orange-500',
        valueColor: 'text-orange-500',
    },
    success: {
        card: 'rounded-lg border bg-green-500/10 p-6 shadow-sm',
        iconBg: 'bg-green-500/20',
        iconColor: 'text-green-500',
        valueColor: 'text-green-500',
    },
    info: {
        card: 'rounded-lg border bg-blue-500/10 p-6 shadow-sm',
        iconBg: 'bg-blue-500/20',
        iconColor: 'text-blue-500',
        valueColor: 'text-blue-500',
    },
};

export function StatsCard({
    title,
    value,
    icon: Icon,
    variant = 'default',
}: StatsCardProps) {
    const classes = variantClasses[variant];

    return (
        <div className={classes.card}>
            <div className="flex items-center gap-3">
                <div className={`rounded-full p-3 ${classes.iconBg}`}>
                    <Icon className={`h-6 w-6 ${classes.iconColor}`} />
                </div>
                <div>
                    <p className="text-sm font-medium text-muted-foreground">
                        {title}
                    </p>
                    <p className={`text-3xl font-bold ${classes.valueColor}`}>
                        {value}
                    </p>
                </div>
            </div>
        </div>
    );
}
