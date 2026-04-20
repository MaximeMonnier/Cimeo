import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { GitCompareArrows } from 'lucide-react';
import {
    Bar,
    BarChart,
    CartesianGrid,
    Legend,
    Line,
    LineChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';

// ─── Types ────────────────────────────────────────────────────────────────────

interface YearKpi {
    year: number;
    total: number;
    altares_ref: number | null;
    ecart_pct: number | null;
    is_partial: boolean;
}

interface KpisData {
    years: Record<number, YearKpi>;
    evolution: number | null;
    note_partiel: string | null;
}

interface MensuelRow {
    mois: string;
    2024: number;
    2025: number;
}

interface SecteurRow {
    famille: string;
    2024: number;
    2025: number;
    variation: number | null;
}

interface ComparaisonPageProps {
    kpis: KpisData | null;
    mensuel_compare: MensuelRow[] | null;
    secteurs_compare: SecteurRow[] | null;
}

// ─── Constantes & helpers ─────────────────────────────────────────────────────

const MONTH_LABELS: Record<string, string> = {
    '01': 'Jan', '02': 'Fév', '03': 'Mar', '04': 'Avr',
    '05': 'Mai', '06': 'Jun', '07': 'Jul', '08': 'Aoû',
    '09': 'Sep', '10': 'Oct', '11': 'Nov', '12': 'Déc',
};

const COLOR_2024 = '#94a3b8';
const COLOR_2025 = '#3b82f6';

function fmtN(n: number): string {
    return n.toLocaleString('fr-FR');
}

function EvoBadge({ value }: { value: number | null }) {
    if (value === null) return <span className="text-xs text-muted-foreground">N/D</span>;
    const sign = value > 0 ? '+' : '';
    const cls = value > 0
        ? 'bg-green-100 text-green-800'
        : value < 0
          ? 'bg-red-100 text-red-800'
          : 'bg-gray-100 text-gray-700';
    return <Badge className={`${cls} font-mono text-xs`}>{sign}{value}%</Badge>;
}

// ─── Page ─────────────────────────────────────────────────────────────────────

export default function Comparaison({ kpis, mensuel_compare, secteurs_compare }: ComparaisonPageProps) {
    const mensuelData = (mensuel_compare ?? []).map(r => ({
        ...r,
        label: MONTH_LABELS[r.mois] ?? r.mois,
    }));

    const has2024Data = (mensuel_compare ?? []).some(r => r[2024] > 0);

    return (
        <AppSidebarLayout>
            <div className="space-y-6">

                {/* ── En-tête ── */}
                <div>
                    <h1 className="text-3xl font-bold mb-1 flex items-center gap-2">
                        <GitCompareArrows className="h-7 w-7 text-primary" />
                        Comparaison 2024 / 2025
                    </h1>
                    <p className="text-muted-foreground">
                        Évolution annuelle des cessions de fonds BODACC.
                    </p>
                </div>

                {/* Avertissement année partielle */}
                {kpis?.note_partiel && (
                    <div className="rounded-md border border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-800">
                        ⚠ {kpis.note_partiel}
                    </div>
                )}

                {/* ── KPIs ── */}
                <div className="grid gap-4 sm:grid-cols-3">

                    <Card>
                        <CardHeader className="pb-2">
                            <p className="text-sm font-medium text-muted-foreground flex items-center gap-2">
                                Cessions 2025
                                {kpis?.years[2025]?.is_partial && (
                                    <Badge className="bg-amber-100 text-amber-800 text-[10px]">partiel</Badge>
                                )}
                            </p>
                        </CardHeader>
                        <CardContent>
                            <p className="text-3xl font-bold text-blue-600 tabular-nums">
                                {kpis?.years[2025] ? fmtN(kpis.years[2025].total) : '–'}
                            </p>
                            {kpis?.years[2025]?.altares_ref && (
                                <p className="mt-1 text-xs text-muted-foreground">
                                    Réf. Altares : {fmtN(kpis.years[2025].altares_ref!)}
                                    {kpis.years[2025].ecart_pct !== null && (
                                        <span className="ml-1">({kpis.years[2025].ecart_pct}% d'écart)</span>
                                    )}
                                </p>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <p className="text-sm font-medium text-muted-foreground flex items-center gap-2">
                                Cessions 2024
                                {kpis?.years[2024]?.is_partial && (
                                    <Badge className="bg-amber-100 text-amber-800 text-[10px]">partiel</Badge>
                                )}
                            </p>
                        </CardHeader>
                        <CardContent>
                            <p className="text-3xl font-bold text-slate-500 tabular-nums">
                                {kpis?.years[2024] ? fmtN(kpis.years[2024].total) : '–'}
                            </p>
                            {kpis?.years[2024]?.altares_ref && (
                                <p className="mt-1 text-xs text-muted-foreground">
                                    Réf. Altares : {fmtN(kpis.years[2024].altares_ref!)}
                                </p>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <p className="text-sm font-medium text-muted-foreground">Évolution</p>
                        </CardHeader>
                        <CardContent>
                            <div className="text-3xl font-bold">
                                <EvoBadge value={kpis?.evolution ?? null} />
                            </div>
                            {kpis?.years[2024] && kpis?.years[2025] && (
                                <p className="mt-1 text-xs text-muted-foreground">
                                    Δ {kpis.years[2025].total - kpis.years[2024].total > 0 ? '+' : ''}
                                    {fmtN(kpis.years[2025].total - kpis.years[2024].total)} cessions
                                </p>
                            )}
                        </CardContent>
                    </Card>
                </div>

                {/* ── Évolution mensuelle ── */}
                <Card>
                    <CardHeader>
                        <CardTitle>Évolution mensuelle</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {!has2024Data ? (
                            <div className="flex h-48 items-center justify-center text-center text-sm text-muted-foreground">
                                Données 2024 non disponibles.<br />
                                Lancez : <code className="ml-1 rounded bg-muted px-1 py-0.5 font-mono text-xs">
                                    php artisan bodacc:scan-year 2024 --resume
                                </code>
                            </div>
                        ) : (
                            <ResponsiveContainer width="100%" height={280}>
                                <LineChart data={mensuelData}>
                                    <CartesianGrid strokeDasharray="3 3" stroke="#f0f0f0" />
                                    <XAxis dataKey="label" tick={{ fontSize: 12 }} />
                                    <YAxis tick={{ fontSize: 12 }} />
                                    <Tooltip formatter={(v: number, n: string) => [fmtN(v), `Cessions ${n}`]} />
                                    <Legend />
                                    <Line type="monotone" dataKey="2024" name="2024" stroke={COLOR_2024} strokeWidth={2} dot={{ r: 3 }} connectNulls />
                                    <Line type="monotone" dataKey="2025" name="2025" stroke={COLOR_2025} strokeWidth={2.5} dot={{ r: 3 }} connectNulls />
                                </LineChart>
                            </ResponsiveContainer>
                        )}
                    </CardContent>
                </Card>

                {/* ── Comparaison sectorielle ── */}
                {(secteurs_compare ?? []).length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle>Par secteur</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <ResponsiveContainer width="100%" height={240} className="mb-6">
                                <BarChart data={secteurs_compare ?? []} layout="vertical" margin={{ left: 120, right: 30, top: 4, bottom: 4 }}>
                                    <CartesianGrid strokeDasharray="3 3" horizontal={false} />
                                    <XAxis type="number" tick={{ fontSize: 11 }} />
                                    <YAxis type="category" dataKey="famille" tick={{ fontSize: 11 }} width={120} />
                                    <Tooltip formatter={(v: number, n: string) => [fmtN(v), `Cessions ${n}`]} />
                                    <Legend />
                                    <Bar dataKey="2024" name="2024" fill={COLOR_2024} radius={[0, 2, 2, 0]} />
                                    <Bar dataKey="2025" name="2025" fill={COLOR_2025} radius={[0, 2, 2, 0]} />
                                </BarChart>
                            </ResponsiveContainer>
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b text-left text-xs text-muted-foreground">
                                            <th className="py-2 pr-4 font-medium">Secteur</th>
                                            <th className="py-2 pr-4 text-right font-medium" style={{ color: COLOR_2024 }}>2024</th>
                                            <th className="py-2 pr-4 text-right font-medium" style={{ color: COLOR_2025 }}>2025</th>
                                            <th className="py-2 text-right font-medium">Évolution</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {(secteurs_compare ?? []).map(row => (
                                            <tr key={row.famille} className="border-b last:border-0 hover:bg-muted/40">
                                                <td className="py-2 pr-4 font-medium">{row.famille}</td>
                                                <td className="py-2 pr-4 text-right tabular-nums text-slate-500">{fmtN(row[2024])}</td>
                                                <td className="py-2 pr-4 text-right tabular-nums font-semibold text-blue-600">{fmtN(row[2025])}</td>
                                                <td className="py-2 text-right"><EvoBadge value={row.variation} /></td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </CardContent>
                    </Card>
                )}

            </div>
        </AppSidebarLayout>
    );
}
