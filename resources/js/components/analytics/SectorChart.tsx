import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { nafShortLabel } from '@/utils/nafUtils';
import {
    BarChart,
    Bar,
    XAxis,
    YAxis,
    CartesianGrid,
    Tooltip,
    ResponsiveContainer,
    Legend,
    Cell,
} from 'recharts';
import { Building2 } from 'lucide-react';

interface SectorChartProps {
    data: Record<string, { count: number; avg_score: number; label?: string }>;
}

interface TooltipPayloadEntry {
    payload?: { nafCode?: string };
    name?: string;
    value?: number;
    color?: string;
}

interface CustomTooltipProps {
    active?: boolean;
    payload?: TooltipPayloadEntry[];
    label?: string;
}

function CustomTooltip({ active, payload, label }: CustomTooltipProps) {
    if (!active || !payload?.length) return null;
    const nafCode = payload[0]?.payload?.nafCode;
    return (
        <div style={{
            backgroundColor: 'hsl(var(--card))',
            border: '1px solid hsl(var(--border))',
            borderRadius: '6px',
            padding: '8px 12px',
            fontSize: '13px',
        }}>
            <p style={{ marginBottom: 4, fontWeight: 600 }}>
                {nafCode ? `${label} (NAF ${nafCode})` : label}
            </p>
            {payload.map((entry, i) => (
                <p key={i} style={{ margin: '2px 0', color: entry.color }}>
                    {entry.name === 'count'    ? 'Opportunités' :
                     entry.name === 'avgScore' ? 'Score moyen'  : entry.name}
                    {' : '}
                    {entry.value}
                </p>
            ))}
        </div>
    );
}

export default function SectorChart({ data }: SectorChartProps) {
    const chartData = Object.entries(data).map(([naf, values]) => ({
        // Priorité : label fourni par le backend, sinon fallback nafShortLabel
        sector:   values.label ? truncate(values.label) : nafShortLabel(naf),
        nafCode:  naf,
        count:    values.count,
        avgScore: values.avg_score,
    }));

    const getBarColor = (avgScore: number) => {
        if (avgScore >= 75) return 'hsl(142 76% 36%)'; // green
        if (avgScore >= 60) return 'hsl(221 83% 53%)'; // blue
        if (avgScore >= 40) return 'hsl(48 96% 53%)';  // yellow
        return 'hsl(0 84% 60%)';                        // red
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    <Building2 className="h-5 w-5" />
                    Distribution par Secteur d'Activité
                </CardTitle>
                <p className="text-sm text-muted-foreground mt-1">
                    Top 10 secteurs avec le plus d'opportunités qualifiées (score 60+)
                </p>
            </CardHeader>
            <CardContent>
                <ResponsiveContainer width="100%" height={350}>
                    <BarChart
                        data={chartData}
                        margin={{ top: 5, right: 30, left: 20, bottom: 5 }}
                    >
                        <CartesianGrid strokeDasharray="3 3" />
                        <XAxis
                            dataKey="sector"
                            style={{ fontSize: '11px' }}
                            angle={-35}
                            textAnchor="end"
                            height={90}
                        />
                        <YAxis style={{ fontSize: '12px' }} />
                        <Tooltip content={<CustomTooltip />} />
                        <Legend
                            formatter={(value) => {
                                if (value === 'count')    return 'Opportunités';
                                if (value === 'avgScore') return 'Score moyen';
                                return value;
                            }}
                        />
                        <Bar dataKey="count" name="count" radius={[8, 8, 0, 0]}>
                            {chartData.map((entry, index) => (
                                <Cell
                                    key={`cell-${index}`}
                                    fill={getBarColor(entry.avgScore)}
                                />
                            ))}
                        </Bar>
                    </BarChart>
                </ResponsiveContainer>
            </CardContent>
        </Card>
    );
}

function truncate(s: string, max = 22): string {
    return s.length > max ? s.slice(0, max - 1) + '…' : s;
}
