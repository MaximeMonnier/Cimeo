import {
    Bar,
    BarChart,
    Cell,
    LabelList,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';

export interface SecteurData {
    famille: string;
    count: number;
    pct: number;
    top_departement: string | null;
    variation_mensuelle: number | null;
    inpi_pct?: number;
    capital_moyen?: number | null;
    reprise_count?: number;
    reprise_avg_score?: number | null;
    reprise_sector_filter?: string;
}

export const FAMILLE_COLORS: Record<string, string> = {
    'Restauration & CHR':          '#f59e0b',
    'Commerce alimentaire':        '#0ea5e9',
    'Commerce non alimentaire':    '#6366f1',
    'Artisanat & Services':        '#8b5cf6',
    'BTP & Construction':          '#f97316',
    'Santé & Pharmacie':           '#ec4899',
    'Transport & Logistique':      '#06b6d4',
    'Immobilier':                  '#eab308',
    'Autres / Non classé':         '#94a3b8',
};

export function getFamilleColor(famille: string): string {
    return FAMILLE_COLORS[famille] ?? '#94a3b8';
}

interface Props {
    data: SecteurData[];
    selectedFamille: string | null;
    onSelect: (famille: string | null) => void;
}

const CustomTooltip = ({ active, payload }: { active?: boolean; payload?: { payload: SecteurData }[] }) => {
    if (!active || !payload?.length) return null;
    const d = payload[0].payload;
    return (
        <div className="bg-popover border rounded-lg shadow-lg px-3 py-2 text-sm">
            <p className="font-semibold mb-1">{d.famille}</p>
            <p>{d.count.toLocaleString('fr-FR')} cessions</p>
            <p className="text-muted-foreground">{d.pct}% du total</p>
            {d.top_departement && (
                <p className="text-muted-foreground">Dpt. le + actif : <strong>{d.top_departement}</strong></p>
            )}
        </div>
    );
};

export default function SecteurBarChart({ data, selectedFamille, onSelect }: Props) {
    // Top 10 trié par count DESC, inversé pour affichage horizontal (Recharts affiche en bas→haut)
    const top10 = [...data].sort((a, b) => b.count - a.count).slice(0, 10).reverse();

    const handleClick = (entry: { famille: string }) => {
        onSelect(selectedFamille === entry.famille ? null : entry.famille);
    };

    return (
        <ResponsiveContainer width="100%" height={340}>
            <BarChart
                data={top10}
                layout="vertical"
                margin={{ top: 4, right: 80, left: 0, bottom: 4 }}
            >
                <XAxis type="number" hide />
                <YAxis
                    type="category"
                    dataKey="famille"
                    width={160}
                    tick={{ fontSize: 11 }}
                    tickFormatter={v => v.length > 22 ? v.slice(0, 21) + '…' : v}
                />
                <Tooltip content={<CustomTooltip />} />
                <Bar
                    dataKey="count"
                    radius={[0, 4, 4, 0]}
                    cursor="pointer"
                    onClick={handleClick}
                >
                    <LabelList
                        dataKey="count"
                        position="right"
                        style={{ fontSize: 11, fill: '#64748b' }}
                        formatter={(v: number) => v.toLocaleString('fr-FR')}
                    />
                    {top10.map(entry => (
                        <Cell
                            key={entry.famille}
                            fill={getFamilleColor(entry.famille)}
                            opacity={selectedFamille && selectedFamille !== entry.famille ? 0.3 : 1}
                        />
                    ))}
                </Bar>
            </BarChart>
        </ResponsiveContainer>
    );
}
