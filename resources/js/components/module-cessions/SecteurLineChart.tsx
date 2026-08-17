import { useState } from 'react';
import {
    CartesianGrid,
    Legend,
    Line,
    LineChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import { getFamilleColor } from './SecteurBarChart';
import { familleLabel } from '@/utils/nafUtils';

export interface MensuelData {
    famille: string;
    mois: number;
    count: number;
}

interface Props {
    data: MensuelData[];
    selectedFamille: string | null;
}

const MOIS_LABELS = ['', 'Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Jun', 'Jul', 'Aoû', 'Sep', 'Oct', 'Nov', 'Déc'];

export default function SecteurLineChart({ data, selectedFamille }: Props) {
    // Familles uniques triées par volume total (top 5 par défaut)
    const familleVolumes = [...new Set(data.map(d => d.famille))].map(f => ({
        famille: f,
        total: data.filter(d => d.famille === f).reduce((s, d) => s + d.count, 0),
    })).sort((a, b) => b.total - a.total);

    const top5 = familleVolumes.slice(0, 5).map(f => f.famille);

    // Familles visibles : si selectedFamille, affiche seulement celle-là ; sinon top5
    const defaultVisible = selectedFamille ? [selectedFamille] : top5;
    const [visibles, setVisibles] = useState<string[]>(defaultVisible);

    // Rebuild quand selectedFamille change
    const effectiveVisibles = selectedFamille
        ? [selectedFamille]
        : visibles;

    const truncate = (t: string) => (t.length > 20 ? t.slice(0, 19) + '…' : t);

    const toggleFamille = (f: string) => {
        setVisibles(prev =>
            prev.includes(f) ? prev.filter(x => x !== f) : [...prev, f]
        );
    };

    // Pivot : [{mois: 1, restauration_chr: 12, btp_construction: 5, ...}] — clés = SLUGS
    const pivoted = Array.from({ length: 12 }, (_, i) => {
        const mois = i + 1;
        const entry: Record<string, number | string> = { mois, label: MOIS_LABELS[mois] };
        for (const f of familleVolumes.map(x => x.famille)) {
            entry[f] = data.find(d => d.famille === f && d.mois === mois)?.count ?? 0;
        }
        return entry;
    });

    return (
        <div>
            {/* Légende cliquable (seulement si pas de selectedFamille) */}
            {!selectedFamille && (
                <div className="flex flex-wrap gap-2 mb-3">
                    {familleVolumes.map(({ famille }) => (
                        <button
                            key={famille}
                            onClick={() => toggleFamille(famille)}
                            className={`flex items-center gap-1.5 text-xs px-2 py-1 rounded-full border transition-colors ${
                                effectiveVisibles.includes(famille)
                                    ? 'border-transparent bg-muted'
                                    : 'border-dashed opacity-40'
                            }`}
                        >
                            <span
                                className="inline-block w-2.5 h-2.5 rounded-full"
                                style={{ background: getFamilleColor(famille) }}
                            />
                            {truncate(familleLabel(famille))}
                        </button>
                    ))}
                </div>
            )}

            <ResponsiveContainer width="100%" height={260}>
                <LineChart data={pivoted} margin={{ top: 4, right: 16, left: 0, bottom: 4 }}>
                    <CartesianGrid strokeDasharray="3 3" vertical={false} stroke="#f1f5f9" />
                    <XAxis dataKey="label" tick={{ fontSize: 11 }} />
                    <YAxis tick={{ fontSize: 11 }} />
                    <Tooltip
                        formatter={(value: number, name: string) => [
                            value.toLocaleString('fr-FR'),
                            name,
                        ]}
                        labelFormatter={(label) => `Mois : ${label}`}
                    />
                    {familleVolumes.map(({ famille }) => (
                        effectiveVisibles.includes(famille) ? (
                            <Line
                                key={famille}
                                type="monotone"
                                dataKey={famille}
                                // Sans `name`, le tooltip retombe sur `dataKey` — donc le slug.
                                name={familleLabel(famille)}
                                stroke={getFamilleColor(famille)}
                                strokeWidth={2}
                                dot={false}
                                activeDot={{ r: 4 }}
                            />
                        ) : null
                    ))}
                </LineChart>
            </ResponsiveContainer>
        </div>
    );
}
