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

/**
 * Au-delà de 8 séries, la couleur cesse d'identifier : aucune palette ne sépare 25 teintes
 * (vérifié — même une palette de référence à 8 échoue sur toutes les paires). Le reste est donc
 * AGRÉGÉ, jamais colorié d'une 26ᵉ nuance.
 *
 * ⚠️ La queue reste atteignable : cliquer une ligne du tableau « Détail par secteur » pose
 *    `selectedFamille` et trace cette famille seule — y compris hors du top 8.
 */
const TOP_N = 8;

/**
 * Clé de la série agrégée. Volontairement PAS « autres » : `autres_non_classe` est une vraie
 * famille NAF (2ᵉ par volume en cessions). Deux « Autres » dans la même légende seraient
 * indéchiffrables — d'où un libellé qui dit son compte (« 17 autres secteurs ») et un gris
 * plus sombre que celui de la famille.
 */
const AUTRES_KEY = '__autres_secteurs__';
const AUTRES_COLOR = '#475569';

export default function SecteurLineChart({ data, selectedFamille }: Props) {
    // Familles uniques triées par volume total (top 5 par défaut)
    const familleVolumes = [...new Set(data.map(d => d.famille))].map(f => ({
        famille: f,
        total: data.filter(d => d.famille === f).reduce((s, d) => s + d.count, 0),
    })).sort((a, b) => b.total - a.total);

    const tete  = familleVolumes.slice(0, TOP_N).map(f => f.famille);
    const queue = familleVolumes.slice(TOP_N).map(f => f.famille);

    /**
     * Séries traçables : la tête, puis l'agrégat s'il reste quelque chose.
     *
     * ⚠️ Une famille SÉLECTIONNÉE depuis le tableau prime, même hors du top 8 — sinon cliquer
     *    « Agriculture & Sylviculture » (24ᵉ par volume) afficherait une courbe VIDE, la série
     *    étant demandée mais absente de la liste tracée.
     */
    const series = selectedFamille
        ? [selectedFamille]
        : queue.length > 0 ? [...tete, AUTRES_KEY] : tete;

    const serieLabel = (f: string) =>
        f === AUTRES_KEY ? `${queue.length} autres secteurs` : familleLabel(f);
    const serieColor = (f: string) =>
        f === AUTRES_KEY ? AUTRES_COLOR : getFamilleColor(f);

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

    // Pivot : [{mois: 1, restauration: 12, btp_construction: 5, ...}] — clés = SLUGS
    const pivoted = Array.from({ length: 12 }, (_, i) => {
        const mois = i + 1;
        const entry: Record<string, number | string> = { mois, label: MOIS_LABELS[mois] };
        for (const f of familleVolumes.map(x => x.famille)) {
            entry[f] = data.find(d => d.famille === f && d.mois === mois)?.count ?? 0;
        }
        // La queue est SOMMÉE, pas masquée : son volume reste lisible sur le graphe.
        entry[AUTRES_KEY] = queue.reduce((s, f) => s + ((entry[f] as number) ?? 0), 0);
        return entry;
    });

    return (
        <div>
            {/* Légende cliquable (seulement si pas de selectedFamille) */}
            {!selectedFamille && (
                <div className="flex flex-wrap gap-2 mb-3">
                    {series.map((famille) => (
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
                                style={{ background: serieColor(famille) }}
                            />
                            {truncate(serieLabel(famille))}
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
                    {series.map((famille) => (
                        effectiveVisibles.includes(famille) ? (
                            <Line
                                key={famille}
                                type="monotone"
                                dataKey={famille}
                                // Sans `name`, le tooltip retombe sur `dataKey` — donc le slug.
                                name={serieLabel(famille)}
                                stroke={serieColor(famille)}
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
