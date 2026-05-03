import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    AreaChart,
    Area,
    XAxis,
    YAxis,
    CartesianGrid,
    Tooltip,
    ResponsiveContainer,
} from 'recharts';
import { TrendingUp } from 'lucide-react';
import type { TimelineDataPoint } from '@/types';

interface TimelineChartProps {
    data: TimelineDataPoint[];
    months?: number;
    onMonthsChange?: (months: number) => void;
}

const MONTHS_OPTIONS = [
    { value: 6, label: '6 mois' },
    { value: 12, label: '12 mois' },
    { value: 24, label: '24 mois' },
];

interface TooltipPayload {
    value: number;
}

interface CustomTooltipProps {
    active?: boolean;
    payload?: TooltipPayload[];
    label?: string;
}

function CustomTooltip({ active, payload, label }: CustomTooltipProps) {
    if (!active || !payload?.length) return null;
    return (
        <div className="rounded-lg border bg-background px-4 py-3 shadow-lg">
            <p className="mb-1 text-xs font-medium text-muted-foreground uppercase tracking-wide">{label}</p>
            <p className="text-2xl font-bold text-primary">{payload[0].value}</p>
            <p className="text-xs text-muted-foreground">procédures détectées</p>
        </div>
    );
}

export default function TimelineChart({ data, months = 6, onMonthsChange }: TimelineChartProps) {
    const total = data.reduce((sum, d) => sum + d.count, 0);
    const max = Math.max(...data.map((d) => d.count), 1);
    const last = data[data.length - 1]?.count ?? 0;
    const prev = data[data.length - 2]?.count ?? 0;
    const trend = prev > 0 ? Math.round(((last - prev) / prev) * 100) : 0;

    return (
        <Card className="overflow-hidden">
            <CardHeader className="pb-2">
                <div className="flex items-start justify-between gap-4">
                    <div>
                        <CardTitle className="flex items-center gap-2">
                            <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-primary/10">
                                <TrendingUp className="h-4 w-4 text-primary" />
                            </div>
                            Évolution des Annonces BODACC
                        </CardTitle>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Procédures collectives détectées par mois — {months} derniers mois
                        </p>
                    </div>
                    <div className="flex flex-col items-end gap-2">
                        <div className="text-right">
                            <div className="text-2xl font-bold">{total.toLocaleString('fr-FR')}</div>
                            <div className="flex items-center justify-end gap-1 text-xs">
                                {trend !== 0 && (
                                    <span className={trend > 0 ? 'text-red-500' : 'text-green-600'}>
                                        {trend > 0 ? '↑' : '↓'} {Math.abs(trend)}%
                                    </span>
                                )}
                                <span className="text-muted-foreground">vs mois précédent</span>
                            </div>
                        </div>
                        {onMonthsChange && (
                            <select
                                aria-label="Période d'analyse"
                                value={months}
                                onChange={e => onMonthsChange(Number(e.target.value))}
                                className="rounded-md border border-input bg-background px-2 py-1 text-xs shadow-sm focus:outline-none focus:ring-2 focus:ring-ring"
                            >
                                {MONTHS_OPTIONS.map(o => (
                                    <option key={o.value} value={o.value}>{o.label}</option>
                                ))}
                            </select>
                        )}
                    </div>
                </div>
            </CardHeader>
            <CardContent className="pt-2 pb-4">
                <ResponsiveContainer width="100%" height={260}>
                    <AreaChart data={data} margin={{ top: 10, right: 10, left: -10, bottom: 0 }}>
                        <defs>
                            <linearGradient id="colorCount" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="5%" stopColor="hsl(var(--primary))" stopOpacity={0.2} />
                                <stop offset="95%" stopColor="hsl(var(--primary))" stopOpacity={0} />
                            </linearGradient>
                        </defs>
                        <CartesianGrid
                            strokeDasharray="3 3"
                            stroke="hsl(var(--border))"
                            strokeOpacity={0.5}
                            vertical={false}
                        />
                        <XAxis
                            dataKey="month"
                            tick={{ fontSize: 12, fill: 'hsl(var(--muted-foreground))' }}
                            axisLine={false}
                            tickLine={false}
                            dy={8}
                        />
                        <YAxis
                            tick={{ fontSize: 12, fill: 'hsl(var(--muted-foreground))' }}
                            axisLine={false}
                            tickLine={false}
                            domain={[0, max + Math.ceil(max * 0.15)]}
                            width={36}
                        />
                        <Tooltip content={<CustomTooltip />} cursor={{ stroke: 'hsl(var(--primary))', strokeWidth: 1, strokeDasharray: '4 4' }} />
                        <Area
                            type="monotone"
                            dataKey="count"
                            name="Annonces"
                            stroke="hsl(var(--primary))"
                            strokeWidth={2.5}
                            fill="url(#colorCount)"
                            dot={{
                                fill: 'hsl(var(--background))',
                                stroke: 'hsl(var(--primary))',
                                strokeWidth: 2.5,
                                r: 5,
                            }}
                            activeDot={{
                                fill: 'hsl(var(--primary))',
                                stroke: 'hsl(var(--background))',
                                strokeWidth: 3,
                                r: 7,
                            }}
                        />
                    </AreaChart>
                </ResponsiveContainer>
            </CardContent>
        </Card>
    );
}
