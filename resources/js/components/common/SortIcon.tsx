import { ArrowUpDown, ChevronDown, ChevronUp } from 'lucide-react';

/**
 * Indicateur de tri d'un en-tête de tableau — le composant du projet, à réutiliser.
 *
 * ⚠️ `ModuleCessions/Entreprises.tsx` garde sa propre variante (autre jeu d'icônes) : la fusionner
 * changerait son apparence, c'est une décision visuelle et non un nettoyage.
 */
export default function SortIcon({
    col,
    sortBy,
    sortDir,
}: {
    col: string;
    sortBy: string;
    sortDir: string;
}) {
    if (sortBy !== col)
        return (
            <ArrowUpDown className="ml-1 inline-block h-3.5 w-3.5 opacity-40" />
        );
    return sortDir === 'asc' ? (
        <ChevronUp className="ml-1 inline-block h-3.5 w-3.5 text-primary" />
    ) : (
        <ChevronDown className="ml-1 inline-block h-3.5 w-3.5 text-primary" />
    );
}
