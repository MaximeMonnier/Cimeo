import { useCallback, useEffect, useState } from 'react';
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
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';

// ── Types ─────────────────────────────────────────────────────────────────────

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
    label?: string;
}

interface SecteurRow {
    famille: string;
    2024: number;
    2025: number;
    variation: number | null;
}

// ── Constantes ────────────────────────────────────────────────────────────────

const MONTH_LABELS: Record<string, string> = {
    '01': 'Jan', '02': 'Fév', '03': 'Mar', '04': 'Avr',
    '05': 'Mai', '06': 'Jun', '07': 'Jul', '08': 'Aoû',
    '09': 'Sep', '10': 'Oct', '11': 'Nov', '12': 'Déc',
};

const COLOR_2024 = '#94a3b8';
const COLOR_2025 = '#3b82f6';

// ── Helpers ───────────────────────────────────────────────────────────────────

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

// ── Composant principal ───────────────────────────────────────────────────────

export default function ComparaisonAnnuelle() {
    const [kpis, setKpis] = useState<KpisData | null>(null);
    const [mensuel, setMensuel] = useState<MensuelRow[]>([]);
    const [secteurs, setSecteurs] = useState<SecteurRow[]>([]);
    const [loading, setLoading] = useState(true);

    const fetchAll = useCallback(async () => {
        setLoading(true);
        try {
            const [r1, r2, r3] = await Promise.all([
                fetch('/api/module-cessions/comparaison/kpis'),
                fetch('/api/module-cessions/comparaison/mensuel'),
                fetch('/api/module-cessions/comparaison/secteurs'),
            ]);
            const [k, m, s] = await Promise.all([r1.json(), r2.json(), r3.json()]);
            setKpis(k);
            setMensuel(m);
            setSecteurs(s);
        } catch (e) {
            console.error('Erreur chargement comparaison', e);
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => { fetchAll(); }, [fetchAll]);

    if (loading) {
        return (
            <AppSidebarLayout>
                <div className="flex h-64 items-center justify-center text-muted-foreground">
                    Chargement…
                </div>
            </AppSidebarLayout>
        );
    }

    const kpi2024 = kpis?.years[2024];
    const kpi2025 = kpis?.years[2025];
    const mensuelLabeled: MensuelRow[] = mensuel.map(r => ({
        ...r,
        label: MONTH_LABELS[r.mois] ?? r.mois,
    }));

    return (
        <AppSidebarLayout>
            <div className="space-y-6">

                {/* Alerte données partielles */}
                {kpis?.note_partiel && (
                    <div className="rounded-md border border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-800">
                        ⚠ {kpis.note_partiel}
                    </div>
                )}

                {/* ── Composant 1 — KPIs ──────────────────────────────────────── */}
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                                Cessions 2025
                                {kpi2025?.is_partial && (
                                    <Badge className="bg-amber-100 text-amber-800 text-[10px]">partiel</Badge>
                                )}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-3xl font-bold text-blue-600">
                                {kpi2025 ? fmtN(kpi2025.total) : '–'}
                            </div>
                            {kpi2025?.altares_ref && (
                                <div className="mt-1 text-xs text-muted-foreground">
                                    Réf. Altares : {fmtN(kpi2025.altares_ref)}
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                                Cessions 2024
                                {kpi2024?.is_partial && (
                                    <Badge className="bg-amber-100 text-amber-800 text-[10px]">partiel</Badge>
                                )}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-3xl font-bold text-slate-500">
                                {kpi2024 ? fmtN(kpi2024.total) : '–'}
                            </div>
                            {kpi2024?.altares_ref && (
                                <div className="mt-1 text-xs text-muted-foreground">
                                    Réf. Altares : {fmtN(kpi2024.altares_ref)}
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium text-muted-foreground">
                                Évolution 2024 → 2025
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-3xl font-bold">
                                <EvoBadge value={kpis?.evolution ?? null} />
                            </div>
                            {kpi2024 && kpi2025 && (
                                <div className="mt-1 text-xs text-muted-foreground">
                                    Δ {kpi2025.total - kpi2024.total > 0 ? '+' : ''}
                                    {fmtN(kpi2025.total - kpi2024.total)} cessions
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium text-muted-foreground">
                                Écart vs Altares 2025
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-3xl font-bold">
                                {kpi2025?.ecart_pct !== null && kpi2025?.ecart_pct !== undefined
                                    ? <span className="font-mono">{kpi2025.ecart_pct}%</span>
                                    : '–'
                                }
                            </div>
                            {kpi2025?.altares_ref != null && kpi2025?.total !== undefined && (
                                <div className="mt-1 text-xs text-muted-foreground">
                                    {kpi2025.total > kpi2025.altares_ref ? '+' : ''}
                                    {fmtN(kpi2025.total - kpi2025.altares_ref)} vs réf.{' '}
                                    {fmtN(kpi2025.altares_ref)}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>

                {/* ── Composant 2 — Graphique mensuel ─────────────────────────── */}
                <Card>
                    <CardHeader>
                        <CardTitle>Évolution mensuelle — 2024 vs 2025</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {mensuel.every(r => r[2024] === 0) ? (
                            <div className="flex h-48 items-center justify-center text-center text-sm text-muted-foreground">
                                Données 2024 non disponibles.<br />
                                Lancez :{' '}
                                <code className="ml-1 rounded bg-muted px-1 py-0.5 font-mono text-xs">
                                    php artisan bodacc:scan-year 2024 --resume
                                </code>
                            </div>
                        ) : (
                            <ResponsiveContainer width="100%" height={320}>
                                <LineChart data={mensuelLabeled}>
                                    <CartesianGrid strokeDasharray="3 3" stroke="#f0f0f0" />
                                    <XAxis dataKey="label" tick={{ fontSize: 12 }} />
                                    <YAxis tick={{ fontSize: 12 }} />
                                    <Tooltip
                                        formatter={(value: number, name: string) => [fmtN(value), `Cessions ${name}`]}
                                    />
                                    <Legend />
                                    <Line
                                        type="monotone"
                                        dataKey="2024"
                                        name="2024"
                                        stroke={COLOR_2024}
                                        strokeWidth={2}
                                        dot={{ r: 3 }}
                                        connectNulls
                                    />
                                    <Line
                                        type="monotone"
                                        dataKey="2025"
                                        name="2025"
                                        stroke={COLOR_2025}
                                        strokeWidth={2.5}
                                        dot={{ r: 3 }}
                                        connectNulls
                                    />
                                </LineChart>
                            </ResponsiveContainer>
                        )}
                    </CardContent>
                </Card>

                {/* ── Composant 3 — Tableau + chart sectoriels ────────────────── */}
                <Card>
                    <CardHeader>
                        <CardTitle>Comparaison sectorielle — cessions fonds de commerce</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {secteurs.length === 0 ? (
                            <div className="flex h-32 items-center justify-center text-sm text-muted-foreground">
                                Aucune donnée disponible.
                            </div>
                        ) : (
                            <>
                                <ResponsiveContainer width="100%" height={280} className="mb-6">
                                    <BarChart
                                        data={secteurs}
                                        layout="vertical"
                                        margin={{ left: 120, right: 30, top: 4, bottom: 4 }}
                                    >
                                        <CartesianGrid strokeDasharray="3 3" horizontal={false} />
                                        <XAxis type="number" tick={{ fontSize: 11 }} />
                                        <YAxis
                                            type="category"
                                            dataKey="famille"
                                            tick={{ fontSize: 11 }}
                                            width={120}
                                        />
                                        <Tooltip
                                            formatter={(value: number, name: string) => [fmtN(value), `Cessions ${name}`]}
                                        />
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
                                            {secteurs.map((row) => (
                                                <tr key={row.famille} className="border-b last:border-0 hover:bg-muted/40">
                                                    <td className="py-2 pr-4 font-medium">{row.famille}</td>
                                                    <td className="py-2 pr-4 text-right tabular-nums text-slate-500">
                                                        {fmtN(row[2024])}
                                                    </td>
                                                    <td className="py-2 pr-4 text-right tabular-nums font-semibold text-blue-600">
                                                        {fmtN(row[2025])}
                                                    </td>
                                                    <td className="py-2 text-right">
                                                        <EvoBadge value={row.variation} />
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </>
                        )}
                    </CardContent>
                </Card>

            </div>
        </AppSidebarLayout>
    );
}
