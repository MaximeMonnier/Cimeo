import { useState } from 'react';
import {
    CartesianGrid,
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
    /**
     * Familles à tracer seules, DÉJÀ RÉSOLUES par le serveur.
     *
     * ⚠️ Un tableau et non un slug : depuis les éclatements, un secteur demandé peut en désigner
     *    plusieurs (`tech_numerique` → logiciel_it + medias_communication). Recevoir le slug brut
     *    faisait tracer un `dataKey` absent du pivot — courbe VIDE sous des chiffres justes.
     */
    selectedFamilles: string[];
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

export default function SecteurLineChart({ data, selectedFamilles }: Props) {
    // Ne garder que ce que les données portent réellement : une famille demandée mais absente
    // produirait une série vide, exactement ce que cette prop existe pour éviter.
    const presentes = new Set(data.map(d => d.famille));
    const selection = selectedFamilles.filter(f => presentes.has(f));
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
    const series = selection.length > 0
        ? selection
        : queue.length > 0 ? [...tete, AUTRES_KEY] : tete;

    const serieLabel = (f: string) =>
        f === AUTRES_KEY ? `${queue.length} autres secteurs` : familleLabel(f);
    const serieColor = (f: string) =>
        f === AUTRES_KEY ? AUTRES_COLOR : getFamilleColor(f);

    // On mémorise ce que l'utilisateur a MASQUÉ, pas ce qu'il voit.
    //
    // ⚠️ Deux défauts en un. Le visible était initialisé au top 5 alors que la légende en propose
    //    9 (top 8 + agrégat) : trois familles de tête ET la queue agrégée étaient listées sans
    //    être tracées, le graphe s'ouvrait donc amputé d'une partie de son volume.
    // ⚠️ Et `useState` ne se réinitialise pas : au changement d'année, la liste des séries change
    //    mais pas l'état — une famille entrée dans le top 8 restait invisible. Partir des masquées
    //    rend le visible DÉRIVÉ de `series` à chaque rendu (`resources/CLAUDE.md` §3.2), donc
    //    toujours à jour, et rend toute nouvelle série visible par défaut.
    const [masquees, setMasquees] = useState<string[]>([]);

    const effectiveVisibles = selection.length > 0
        ? selection
        : series.filter(f => !masquees.includes(f));

    const truncate = (t: string) => (t.length > 20 ? t.slice(0, 19) + '…' : t);

    const toggleFamille = (f: string) => {
        setMasquees(prev =>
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
            {/* Légende cliquable — masquée quand une sélection explicite pilote le graphe */}
            {selection.length === 0 && (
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
