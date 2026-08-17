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
import { familleColor, familleLabel } from '@/utils/nafUtils';

export interface SecteurData {
    famille: string;
    count: number;
    pct: number;
    top_departement: string | null;
    variation_mensuelle: number | null;
    inpi_pct?: number;
    capital_moyen?: number | null;
    /** Prix de cession MÉDIAN — indicateur de référence (la moyenne est écrasée par les outliers). */
    prix_median?: number | null;
    /** Prix moyen — conservé en valeur secondaire, utile pour repérer les outliers. */
    prix_moyen?: number | null;
    reprise_count?: number;
    reprise_avg_score?: number | null;
    reprise_sector_filter?: string;
    judiciaire_cnt?: number;
    amiable_cnt?: number;
}

export function getFamilleColor(famille: string): string {
    return familleColor(famille);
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
            <p className="font-semibold mb-1">{familleLabel(d.famille)}</p>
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

    const handleClick = (entry: unknown) => {
        const famille = (entry as SecteurData).famille;
        onSelect(selectedFamille === famille ? null : famille);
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
                    // ⚠️ `dataKey` porte le SLUG (identité de la série) : le tick doit être résolu
                    //    en libellé avant d'être tronqué, sinon l'axe affiche « logiciel_it ».
                    tickFormatter={(v: string) => {
                        const label = familleLabel(v);
                        return label.length > 22 ? label.slice(0, 21) + '…' : label;
                    }}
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
                        formatter={(v: unknown) => typeof v === 'number' ? v.toLocaleString('fr-FR') : String(v)}
                    />
                    {top10.map(entry => (
                        <Cell
                            key={entry.famille}
                            fill={familleColor(entry.famille)}
                            opacity={selectedFamille && selectedFamille !== entry.famille ? 0.3 : 1}
                        />
                    ))}
                </Bar>
            </BarChart>
        </ResponsiveContainer>
    );
}
